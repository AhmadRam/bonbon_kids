<?php

namespace Webkul\Admin\Http\Controllers\Sales;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\View\View;
use Webkul\Admin\DataGrids\Sales\OrderDataGrid;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Http\Resources\AddressResource;
use Webkul\Admin\Http\Resources\CartResource;
use Webkul\Admin\Services\InvoiceEditorService;
use Webkul\Checkout\Facades\Cart;
use Webkul\Checkout\Repositories\CartRepository;
use Webkul\Customer\Repositories\CustomerGroupRepository;
use Webkul\Daftra\Listeners\OrderListener;
use Webkul\Sales\Repositories\OrderCommentRepository;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Transformers\OrderResource;

class OrderController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected OrderRepository $orderRepository,
        protected OrderCommentRepository $orderCommentRepository,
        protected CartRepository $cartRepository,
        protected CustomerGroupRepository $customerGroupRepository,
    ) {}

    /**
     * Display a listing of the resource.
     *
     * @return View
     */
    public function index()
    {
        if (request()->ajax()) {
            return datagrid(OrderDataGrid::class)->process();
        }

        $channels = core()->getAllChannels();

        $groups = $this->customerGroupRepository->findWhere([['code', '<>', 'guest']]);

        return view('admin::sales.orders.index', compact('channels', 'groups'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return View
     */
    public function create(int $cartId)
    {
        $cart = $this->cartRepository->find($cartId);

        if (! $cart) {
            return redirect()->route('admin.sales.orders.index');
        }

        $addresses = AddressResource::collection($cart->customer->addresses);

        $cart = new CartResource($cart);

        return view('admin::sales.orders.create', compact('cart', 'addresses'));
    }

    /**
     * Store order
     */
    public function store(int $cartId)
    {
        $cart = $this->cartRepository->findOrFail($cartId);

        Cart::setCart($cart);

        if (Cart::hasError()) {
            return response()->json([
                'message' => trans('admin::app.sales.orders.create.error'),
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        Cart::collectTotals();

        try {
            $this->validateOrder();
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], Response::HTTP_BAD_REQUEST);
        }

        $cart = Cart::getCart();

        if (! in_array($cart->payment->method, ['cashondelivery', 'moneytransfer'])) {
            return response()->json([
                'message' => trans('admin::app.sales.orders.create.payment-not-supported'),
            ], Response::HTTP_BAD_REQUEST);
        }

        $data = (new OrderResource($cart))->jsonSerialize();

        $order = $this->orderRepository->create($data);

        Cart::removeCart($cart);

        session()->flash('order', trans('admin::app.sales.orders.create.order-placed-success'));

        return new JsonResource([
            'redirect' => true,
            'redirect_url' => route('admin.sales.orders.view', $order->id),
        ]);
    }

    /**
     * Show the view for the specified resource.
     *
     * @return View
     */
    public function view(int $id)
    {
        $order = $this->orderRepository->findOrFail($id);

        return view('admin::sales.orders.view', compact('order'));
    }

    /**
     * Show the edit form for an un-invoiced order.
     *
     * @return View|RedirectResponse
     */
    public function edit(int $id)
    {
        if (
            ! bouncer()->hasPermission('sales.orders.edit')
            && ! bouncer()->hasPermission('sales.invoices.edit')
        ) {
            abort(401, 'This action is unauthorized');
        }

        $order = $this->orderRepository
            ->with([
                'items.product.images',
                'items.product.inventories',
                'items.child.product.images',
                'items.child.product.inventories',
                'addresses',
                'invoices',
                'payment',
            ])
            ->findOrFail($id);

        if ($order->invoices->isNotEmpty()) {
            return redirect()->route('admin.sales.invoices.edit', $order->invoices->first()->id);
        }

        if (in_array($order->status, ['canceled', 'closed'], true)) {
            session()->flash('error', trans('admin::app.sales.orders.edit.cannot-edit-status'));

            return redirect()->route('admin.sales.orders.view', $order->id);
        }

        return view('admin::sales.orders.edit', compact('order'));
    }

    /**
     * Update an un-invoiced order's items, shipping, phone, and optionally create an invoice.
     *
     * @return RedirectResponse
     */
    public function update(Request $request, int $id)
    {
        if (
            ! bouncer()->hasPermission('sales.orders.edit')
            && ! bouncer()->hasPermission('sales.invoices.edit')
        ) {
            abort(401, 'This action is unauthorized');
        }

        $order = $this->orderRepository->with('invoices')->findOrFail($id);

        if ($order->invoices->isNotEmpty()) {
            return redirect()->route('admin.sales.invoices.edit', $order->invoices->first()->id);
        }

        if (in_array($order->status, ['canceled', 'closed'], true)) {
            session()->flash('error', trans('admin::app.sales.orders.edit.cannot-edit-status'));

            return redirect()->route('admin.sales.orders.view', $order->id);
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.order_item_id' => ['nullable', 'integer'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.tax_amount' => ['nullable', 'numeric', 'min:0'],
            'shipping_amount' => ['required', 'numeric', 'min:0'],
            'phone' => ['nullable', 'string', 'max:50'],
            'note' => ['nullable', 'string', 'max:1000'],
            'sync_daftra' => ['nullable', 'boolean'],
            'create_invoice' => ['nullable', 'boolean'],
            'save_and_print' => ['nullable', 'boolean'],
        ], [
            'items.required' => trans('admin::app.sales.invoices.edit.empty-items-error'),
            'items.min' => trans('admin::app.sales.invoices.edit.empty-items-error'),
        ]);

        if ($request->boolean('save_and_print')) {
            $validated['create_invoice'] = true;
        }

        $result = app(InvoiceEditorService::class)->updateOrder(
            $order,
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
            $messageKey = ! empty($result['created_invoice_id'])
                ? 'admin::app.sales.orders.edit.update-and-invoice-success'
                : ($result['daftra_queued']
                    ? 'admin::app.sales.orders.edit.update-success-daftra'
                    : 'admin::app.sales.orders.edit.update-success');

            session()->flash('success', trans($messageKey));
        }

        if ($request->boolean('save_and_print') && ! empty($result['created_invoice_id'])) {
            return redirect()->route('admin.sales.invoices.print', $result['created_invoice_id']);
        }

        if (! empty($result['created_invoice_id'])) {
            return redirect()->route('admin.sales.invoices.view', $result['created_invoice_id']);
        }

        return redirect()->route('admin.sales.orders.view', $order->id);
    }

    /**
     * Reorder action for the specified resource.
     *
     * @return Response
     */
    public function reorder(int $id)
    {
        $order = $this->orderRepository->findOrFail($id);

        $cart = Cart::createCart([
            'customer' => $order->customer,
            'is_active' => false,
        ]);

        Cart::setCart($cart);

        foreach ($order->items as $item) {
            try {
                Cart::addProduct($item->product, $item->additional);
            } catch (\Exception $e) {
                // do nothing
            }
        }

        return redirect()->route('admin.sales.orders.create', $cart->id);
    }

    /**
     * Cancel action for the specified resource.
     *
     * @return Response
     */
    public function cancel(int $id)
    {
        $result = $this->orderRepository->cancel($id);

        if ($result) {
            session()->flash('success', trans('admin::app.sales.orders.view.cancel-success'));
        } else {
            session()->flash('error', trans('admin::app.sales.orders.view.create-error'));
        }

        return redirect()->route('admin.sales.orders.view', $id);
    }

    /**
     * Add comment to the order
     *
     * @return Response
     */
    public function comment(int $id)
    {
        $validatedData = $this->validate(request(), [
            'comment' => 'required',
            'customer_notified' => 'sometimes|sometimes',
        ]);

        $validatedData['order_id'] = $id;

        Event::dispatch('sales.order.comment.create.before');

        $comment = $this->orderCommentRepository->create($validatedData);

        Event::dispatch('sales.order.comment.create.after', $comment);

        session()->flash('success', trans('admin::app.sales.orders.view.comment-success'));

        return redirect()->route('admin.sales.orders.view', $id);
    }

    /**
     * Result of search product.
     *
     * @return JsonResponse
     */
    public function search()
    {
        $orders = $this->orderRepository->scopeQuery(function ($query) {
            return $query->where('customer_email', 'like', '%'.urldecode(request()->input('query')).'%')
                ->orWhere('status', 'like', '%'.urldecode(request()->input('query')).'%')
                ->orWhere(DB::raw('CONCAT(customer_first_name, " ", customer_last_name)'), 'like', '%'.urldecode(request()->input('query')).'%')
                ->orWhere('increment_id', request()->input('query'))
                ->orderBy('created_at', 'desc');
        })->paginate(10);

        foreach ($orders as $key => $order) {
            $orders[$key]['formatted_created_at'] = core()->formatDate($order->created_at, 'd M Y');

            $orders[$key]['status_label'] = $order->status_label;

            $orders[$key]['customer_full_name'] = $order->customer_full_name;
        }

        return response()->json($orders);
    }

    /**
     * Validate order before creation.
     *
     * @return void|\Exception
     */
    public function validateOrder()
    {
        $cart = Cart::getCart();

        if (! Cart::haveMinimumOrderAmount()) {
            throw new \Exception(trans('admin::app.sales.orders.create.minimum-order-error', [
                'amount' => core()->formatPrice(core()->getConfigData('sales.order_settings.minimum_order.minimum_order_amount') ?: 0),
            ]));
        }

        if (
            $cart->haveStockableItems()
            && ! $cart->shipping_address
        ) {
            throw new \Exception(trans('admin::app.sales.orders.create.check-shipping-address'));
        }

        if (! $cart->billing_address) {
            throw new \Exception(trans('admin::app.sales.orders.create.check-billing-address'));
        }

        if (
            $cart->haveStockableItems()
            && ! $cart->selected_shipping_rate
        ) {
            throw new \Exception(trans('admin::app.sales.orders.create.specify-shipping-method'));
        }

        if (! $cart->payment) {
            throw new \Exception(trans('admin::app.sales.orders.create.specify-payment-method'));
        }
    }

    /**
     * Manually sync an unsynced order invoice to Daftra and report any Daftra validation/stock errors directly.
     *
     * @return RedirectResponse
     */
    public function createDaftraInvoice(int $orderId)
    {
        if (
            ! bouncer()->hasPermission('sales.invoices.create')
            && ! bouncer()->hasPermission('sales.invoices.edit')
            && ! bouncer()->hasPermission('sales.orders.view')
        ) {
            abort(401, 'This action is unauthorized');
        }

        $order = $this->orderRepository->findOrFail($orderId);

        if (! empty($order->daftra_invoice_id)) {
            session()->flash(
                'warning',
                trans('admin::app.sales.orders.view.daftra-already-synced', ['id' => $order->daftra_invoice_id])
            );

            return redirect()->back();
        }

        if (in_array($order->status, ['canceled', 'closed'], true)) {
            session()->flash('error', trans('admin::app.sales.orders.view.daftra-canceled-error'));

            return redirect()->back();
        }

        try {
            app(OrderListener::class)->syncOrderToDaftra($order, true);

            $order->refresh();

            if ($order->daftra_invoice_id) {
                session()->flash(
                    'success',
                    trans('admin::app.sales.orders.view.daftra-create-success', ['id' => $order->daftra_invoice_id])
                );
            } else {
                session()->flash('warning', trans('admin::app.sales.orders.view.daftra-create-empty'));
            }
        } catch (\Throwable $e) {
            session()->flash(
                'error',
                trans('admin::app.sales.orders.view.daftra-create-error', [
                    'reason' => OrderListener::formatDaftraError($e),
                ])
            );
        }

        return redirect()->back();
    }
}
