<?php

namespace Webkul\Admin\Http\Controllers\Sales;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Webkul\Admin\DataGrids\Sales\OrderRefundDataGrid;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Daftra\Listeners\OrderListener;
use Webkul\Sales\Exceptions\InvalidRefundQuantityException;
use Webkul\Sales\Jobs\CreateDaftraOrderRefund;
use Webkul\Sales\Repositories\OrderItemRepository;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Repositories\RefundRepository;

class RefundController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected OrderRepository $orderRepository,
        protected OrderItemRepository $orderItemRepository,
        protected RefundRepository $refundRepository
    ) {}

    /**
     * Display a listing of the resource.
     *
     * @return View
     */
    public function index()
    {
        if (request()->ajax()) {
            return datagrid(OrderRefundDataGrid::class)->process();
        }

        return view('admin::sales.refunds.index');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return View
     */
    public function create(int $orderId)
    {
        $order = $this->orderRepository->findOrFail($orderId);

        return view('admin::sales.refunds.create', compact('order'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return Response
     */
    public function store(int $orderId)
    {
        $order = $this->orderRepository->findOrFail($orderId);

        if (! $order->canRefund()) {
            session()->flash('error', trans('admin::app.sales.refunds.create.creation-error'));

            return redirect()->back();
        }

        $this->validate(request(), [
            'refund.items' => 'array',
            'refund.items.*' => 'required|numeric|min:0',
            'refund.inventory_source_id' => 'nullable|exists:inventory_sources,id',
            'refund.item_sources' => 'nullable|array',
            'refund.item_sources.*' => 'nullable|exists:inventory_sources,id',
        ]);

        $data = request()->all();

        $data['refund']['shipping'] = (float) ($data['refund']['shipping'] ?? 0);
        $data['refund']['adjustment_refund'] = (float) ($data['refund']['adjustment_refund'] ?? 0);
        $data['refund']['adjustment_fee'] = (float) ($data['refund']['adjustment_fee'] ?? 0);

        $maxShipping = max(0, (float) $order->base_shipping_invoiced - (float) $order->base_shipping_refunded);

        if ($data['refund']['shipping'] > $maxShipping + 0.0001) {
            session()->flash('error', trans('admin::app.sales.refunds.create.refund-limit-error', [
                'amount' => core()->formatBasePrice($maxShipping),
            ]));

            return redirect()->back();
        }

        try {
            $totals = $this->refundRepository->getOrderItemsRefundSummary($data['refund'], $orderId);

            if (! $totals) {
                throw new InvalidRefundQuantityException(trans('admin::app.sales.refunds.create.invalid-qty'));
            }
        } catch (InvalidRefundQuantityException $invalidRefundQuantityException) {
            session()->flash('error', $invalidRefundQuantityException->getMessage());

            return redirect()->back();
        }

        $refundAmount = (float) ($totals['grand_total']['price'] ?? 0);

        if ($refundAmount <= 0) {
            session()->flash('error', trans('admin::app.sales.refunds.create.invalid-refund-amount-error'));

            return redirect()->back();
        }

        $refund = $this->refundRepository->create(array_merge($data, ['order_id' => $orderId]));

        if ($refund) {
            CreateDaftraOrderRefund::dispatch($order->id, $refund->id)->onQueue('daftra');
        }

        session()->flash('success', trans('admin::app.sales.refunds.create.create-success'));

        return redirect()->route('admin.sales.orders.view', $orderId);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return JsonResponse|mixed
     */
    public function updateTotals(int $orderId)
    {
        try {
            $data = $this->refundRepository->getOrderItemsRefundSummary(request()->input(), $orderId);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 400);
        }

        return response()->json($data);
    }

    /**
     * Show the view for the specified resource.
     *
     * @param  int  $id
     * @return View
     */
    public function view($id)
    {
        $refund = $this->refundRepository
            ->with(['items.inventory_source', 'inventory_source'])
            ->findOrFail($id);

        return view('admin::sales.refunds.view', compact('refund'));
    }

    /**
     * Manually push an unsynced refund receipt to Daftra and surface any Daftra errors.
     *
     * @return RedirectResponse
     */
    public function createDaftraRefund(int $id)
    {
        if (
            ! bouncer()->hasPermission('sales.refunds.create')
            && ! bouncer()->hasPermission('sales.refunds.view')
        ) {
            abort(401, 'This action is unauthorized');
        }

        $refund = $this->refundRepository->findOrFail($id);

        if (! empty($refund->daftra_refund_id)) {
            session()->flash(
                'warning',
                trans('admin::app.sales.refunds.view.daftra-already-synced', ['id' => $refund->daftra_refund_id])
            );

            return redirect()->back();
        }

        try {
            CreateDaftraOrderRefund::dispatchSync($refund->order_id, $refund->id);

            $refund->refresh();

            if ($refund->daftra_refund_id) {
                session()->flash(
                    'success',
                    trans('admin::app.sales.refunds.view.daftra-create-success', ['id' => $refund->daftra_refund_id])
                );
            } else {
                session()->flash('warning', trans('admin::app.sales.refunds.view.daftra-create-empty'));
            }
        } catch (\Throwable $e) {
            session()->flash(
                'error',
                trans('admin::app.sales.refunds.view.daftra-create-error', [
                    'reason' => OrderListener::formatDaftraError($e),
                ])
            );
        }

        return redirect()->back();
    }
}
