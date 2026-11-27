<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\PaymentOrder;
use App\Services\Orders\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orders,
    ) {}

    public function show(Request $request, string $token): View
    {
        $order = $this->resolve($token);

        $order->load([
            'beneficiary',
            'virtualAccount',
            'collections',
            'settlement.payouts',
            'events',
        ]);

        return view('orders.show', [
            'order' => $order,
            'isNew' => $request->boolean('created') || (bool) session('order_created'),
            'managementToken' => $token,
        ]);
    }

    public function duplicate(string $token): RedirectResponse
    {
        $order = $this->resolve($token);
        $result = $this->orders->duplicate($order);

        return redirect()
            ->route('orders.show', ['token' => $result->managementToken, 'created' => 1])
            ->with('success', 'A new payment request has been created from this one.');
    }

    public function cancel(string $token): RedirectResponse
    {
        $order = $this->resolve($token);

        $this->orders->cancel($order);

        return redirect()
            ->route('orders.show', ['token' => $token])
            ->with('status', 'This payment request has been cancelled. The temporary account can no longer be used.');
    }

    public function receipt(string $token): View
    {
        $order = $this->resolve($token);
        $order->load(['beneficiary', 'collections', 'settlement', 'virtualAccount']);

        return view('orders.receipt', [
            'order' => $order,
            'isPublic' => false,
        ]);
    }

    private function resolve(string $token): PaymentOrder
    {
        $order = PaymentOrder::findBySecureToken($token);

        if ($order === null) {
            throw new NotFoundHttpException('Payment request not found.');
        }

        return $order;
    }
}
