<?php

namespace Webkul\Admin\Http\Controllers\Sales;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\View\View;
use Webkul\Admin\DataGrids\Sales\OrderInvoiceDataGrid;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Http\Requests\MassUpdateRequest;
use Webkul\Admin\Services\InvoiceEditorService;
use Webkul\Core\Traits\PDFHandler;
use Webkul\Product\Models\Product;
use Webkul\Sales\Repositories\InvoiceRepository;
use Webkul\Sales\Repositories\OrderRepository;

class InvoiceController extends Controller
{
    use PDFHandler;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected OrderRepository $orderRepository,
        protected InvoiceRepository $invoiceRepository,
    ) {}

    /**
     * Display a listing of the resource.
     *
     * @return View
     */
    public function index()
    {
        if (request()->ajax()) {
            return datagrid(OrderInvoiceDataGrid::class)->process();
        }

        return view('admin::sales.invoices.index');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return View
     */
    public function create(int $orderId)
    {
        $order = $this->orderRepository->findOrFail($orderId);

        if ($order->payment->method === 'paypal_standard') {
            abort(404);
        }

        return view('admin::sales.invoices.create', compact('order'));
    }

    /**
     * (Store) a newly created resource in storage.
     *
     * @return Response
     */
    public function store(int $orderId)
    {
        $order = $this->orderRepository->findOrFail($orderId);

        if (! $order->canInvoice()) {
            session()->flash('error', trans('admin::app.sales.invoices.create.creation-error'));

            return redirect()->back();
        }

        $this->validate(request(), [
            'invoice.items' => 'required|array',
            'invoice.items.*' => 'required|numeric|min:0',
        ]);

        if (! $this->invoiceRepository->haveProductToInvoice(request()->all())) {
            session()->flash('error', trans('admin::app.sales.invoices.create.product-error'));

            return redirect()->back();
        }

        if (! $this->invoiceRepository->isValidQuantity(request()->all())) {
            session()->flash('error', trans('admin::app.sales.invoices.create.invalid-qty'));

            return redirect()->back();
        }

        $this->invoiceRepository->create(array_merge(request()->all(), [
            'order_id' => $orderId,
        ]));

        session()->flash('success', trans('admin::app.sales.invoices.create.create-success'));

        return redirect()->route('admin.sales.orders.view', $orderId);
    }

    /**
     * Show the view for the specified resource.
     *
     * @return View
     */
    public function view(int $id)
    {
        $invoice = $this->invoiceRepository->findOrFail($id);

        return view('admin::sales.invoices.view', compact('invoice'));
    }

    /**
     * Send duplicate invoice.
     *
     * @return Response
     */
    public function sendDuplicateEmail(Request $request, int $id)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $invoice = $this->invoiceRepository->findOrFail($id);

        Event::dispatch('sales.invoice.send_duplicate_email', [
            'invoice' => $invoice,
            'duplicate_invoice_email' => request()->input('email'),
        ]);

        session()->flash('success', trans('admin::app.sales.invoices.view.invoice-sent'));

        return redirect()->route('admin.sales.invoices.view', $invoice->id);
    }

    /**
     * Print and download the for the specified resource.
     *
     * @return View
     */
    public function printInvoice(int $id)
    {
        app()->setLocale('ar');

        $invoice = $this->invoiceRepository->findOrFail($id);

        return view('admin::sales.invoices.pdf', compact('invoice'));
    }

    /**
     * Show the edit form for the specified invoice.
     *
     * @return View
     */
    public function edit(int $id)
    {
        if (! bouncer()->hasPermission('sales.invoices.edit')) {
            abort(401, 'This action is unauthorized');
        }

        $invoice = $this->invoiceRepository
            ->with([
                'items.product.images',
                'items.product.inventories',
                'items.order_item.child.product.images',
                'items.order_item.child.product.inventories',
                'order.addresses',
                'order.payment',
            ])
            ->findOrFail($id);

        return view('admin::sales.invoices.edit', compact('invoice'));
    }

    /**
     * Update the specified invoice items, shipping, phone, and totals.
     *
     * @return RedirectResponse
     */
    public function update(Request $request, int $id)
    {
        if (! bouncer()->hasPermission('sales.invoices.edit')) {
            abort(401, 'This action is unauthorized');
        }

        $invoice = $this->invoiceRepository->findOrFail($id);

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.invoice_item_id' => ['nullable', 'integer'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.tax_amount' => ['nullable', 'numeric', 'min:0'],
            'shipping_amount' => ['required', 'numeric', 'min:0'],
            'phone' => ['nullable', 'string', 'max:50'],
            'note' => ['nullable', 'string', 'max:1000'],
            'sync_daftra' => ['nullable', 'boolean'],
        ], [
            'items.required' => trans('admin::app.sales.invoices.edit.empty-items-error'),
            'items.min' => trans('admin::app.sales.invoices.edit.empty-items-error'),
        ]);

        $result = app(InvoiceEditorService::class)->updateInvoice(
            $invoice,
            $validated,
            auth()->guard('admin')->user()?->name
        );

        if (! empty($result['daftra_error'])) {
            session()->flash(
                'warning',
                trans('admin::app.sales.invoices.edit.daftra-sync-failed-warning', [
                    'reason' => $result['daftra_error'],
                ])
            );
        } else {
            session()->flash(
                'success',
                $result['daftra_queued']
                    ? trans('admin::app.sales.invoices.edit.update-success-daftra')
                    : trans('admin::app.sales.invoices.edit.update-success')
            );
        }

        if ($request->boolean('save_and_print')) {
            return redirect()->route('admin.sales.invoices.print', $invoice->id);
        }

        return redirect()->route('admin.sales.invoices.view', $invoice->id);
    }

    /**
     * Search active orderable store products (by SKU or name) for swapping/adding invoice items.
     */
    public function searchProducts(Request $request): JsonResponse
    {
        if (
            ! bouncer()->hasPermission('sales.invoices.edit')
            && ! bouncer()->hasPermission('sales.orders.edit')
        ) {
            abort(401, 'This action is unauthorized');
        }

        $query = trim((string) $request->input('query', ''));

        if (mb_strlen($query) < 2) {
            return response()->json(['data' => []]);
        }

        $storeId = (int) config('daftra.store_id', 2);
        $locale = app()->getLocale();
        $like = '%'.$query.'%';

        $matchingIds = DB::table('products')
            ->leftJoin('product_flat', 'products.id', '=', 'product_flat.product_id')
            ->where('products.type', '!=', 'configurable')
            ->where(function ($q) use ($like) {
                $q->where('products.sku', 'like', $like)
                    ->orWhere('product_flat.name', 'like', $like);
            })
            ->select('products.id')
            ->distinct()
            ->limit(15)
            ->pluck('id');

        if ($matchingIds->isEmpty()) {
            return response()->json(['data' => []]);
        }

        $products = Product::with(['images', 'inventories', 'product_flats'])
            ->whereIn('id', $matchingIds)
            ->get();

        $results = $products->map(function (Product $product) use ($storeId, $locale) {
            $flat = $product->product_flats->firstWhere('locale', $locale)
                ?? $product->product_flats->first();

            $sharqInv = $product->inventories
                ->where('inventory_source_id', $storeId)
                ->where('vendor_id', 0)
                ->first();

            $stockQty = $sharqInv
                ? (int) $sharqInv->qty
                : (int) $product->inventories->sum('qty');

            $price = (float) $product->getTypeInstance()->getFinalPrice();

            if ($price <= 0 && $flat && (float) $flat->price > 0) {
                $price = (float) $flat->price;
            }

            return [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $flat->name ?? $product->name ?? $product->sku,
                'type' => $product->type,
                'price' => round($price, 3),
                'formatted_price' => core()->formatBasePrice($price),
                'stock_qty' => $stockQty,
                'image_url' => $product->base_image_url,
            ];
        })->values();

        return response()->json(['data' => $results]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @return Response
     */
    public function massUpdateState(MassUpdateRequest $massUpdateRequest)
    {
        $invoiceIds = $massUpdateRequest->input('indices');

        $invoices = $this->invoiceRepository->findWhereIn('id', $invoiceIds);

        foreach ($invoices as $invoice) {
            $invoice->state = $massUpdateRequest->input('value');

            $invoice->save();
        }

        return new JsonResponse([
            'message' => trans('admin::app.sales.invoices.index.datagrid.mass-update-success'),
        ], 200);
    }
}
