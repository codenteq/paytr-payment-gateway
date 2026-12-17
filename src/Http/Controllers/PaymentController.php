<?php

namespace Webkul\PayTR\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Webkul\Checkout\Facades\Cart;
use Webkul\Checkout\Models\Cart as CartModel;
use Webkul\Customer\Models\Customer;
use Webkul\PayTR\Payment\PayTR;
use Webkul\Sales\Models\OrderPayment;
use Webkul\Sales\Repositories\InvoiceRepository;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Transformers\OrderResource;

class PaymentController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected OrderRepository $orderRepository,
        protected InvoiceRepository $invoiceRepository,
        protected PayTR $paytr
    ) {
        //
    }

    /**
     * Redirects to the PayTR iframe payment page.
     */
    public function redirect(Request $request): View|RedirectResponse
    {
        $cart = Cart::getCart();

        if (! $cart || $cart->items->isEmpty() || ! $cart->billing_address) {
            return redirect()->route('shop.checkout.cart.index')
                ->with('error', 'Cart or billing address is missing.');
        }

        $merchantId = (string) $this->paytr->getMerchantId();
        $merchantKey = (string) $this->paytr->getMerchantKey();
        $merchantSalt = (string) $this->paytr->getMerchantSalt();

        if ($merchantId === '' || $merchantKey === '' || $merchantSalt === '') {
            return redirect()->route('shop.checkout.cart.index')
                ->with('error', 'PayTR payment gateway is not properly configured.');
        }

        $address = $cart->billing_address;
        $user = $cart->customer_id ? Customer::find($cart->customer_id) : null;

        $email = (string) ($user?->email ?: ($cart->customer_email ?: $address->email));
        $paymentAmount = (int) round((float) $cart->grand_total * 100);

        if ($paymentAmount <= 0 || $email === '') {
            return redirect()->route('shop.checkout.cart.index')
                ->with('error', 'Invalid order amount or customer email.');
        }

        // PayTR requires alphanumeric merchant_oid (no special chars).
        $merchantOid = 'PAYTR'.date('YmdHis').random_int(100000, 999999);

        $userName = trim(($cart->customer_first_name ?: $address->first_name).' '.($cart->customer_last_name ?: $address->last_name));
        $userAddress = (string) ($address->address ?: 'N/A');
        $userPhone = (string) ($user?->phone ?: ($address->phone ?: '05000000000'));
        $merchantOkUrl = route('paytr.success');
        $merchantFailUrl = route('paytr.cancel');

        $userBaskets = [];
        foreach ($cart->items as $product) {
            $userBaskets[] = [
                $product->name,
                number_format((float) $product->price, 2, '.', ''),
                (int) $product->quantity,
            ];
        }

        $userBasket = base64_encode(json_encode($userBaskets));
        $userIp = $request->ip() ?: '127.0.0.1';
        $timeoutLimit = '30';
        $debugOn = $this->paytr->isDebugOn() ? 1 : 0;
        $testMode = $this->paytr->isSandbox() ? 1 : 0;
        $noInstallment = 0;
        $maxInstallment = 0;
        $currency = strtoupper((string) ($cart->cart_currency_code ?: 'TL'));
        if ($currency === 'TRY') {
            $currency = 'TL';
        }

        $hashStr = $merchantId.$userIp.$merchantOid.$email.$paymentAmount.$userBasket.$noInstallment.$maxInstallment.$currency.$testMode;
        $paytrToken = base64_encode(hash_hmac('sha256', $hashStr.$merchantSalt, $merchantKey, true));

        $postVals = [
            'merchant_id'       => $merchantId,
            'user_ip'           => $userIp,
            'merchant_oid'      => $merchantOid,
            'email'             => $email,
            'payment_amount'    => $paymentAmount,
            'paytr_token'       => $paytrToken,
            'user_basket'       => $userBasket,
            'debug_on'          => $debugOn,
            'no_installment'    => $noInstallment,
            'max_installment'   => $maxInstallment,
            'user_name'         => $userName,
            'user_address'      => $userAddress,
            'user_phone'        => $userPhone,
            'merchant_ok_url'   => $merchantOkUrl,
            'merchant_fail_url' => $merchantFailUrl,
            'timeout_limit'     => $timeoutLimit,
            'currency'          => $currency,
            'test_mode'         => $testMode,
        ];

        try {
            $response = Http::asForm()
                ->timeout(20)
                ->post('https://www.paytr.com/odeme/api/get-token', $postVals);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('shop.checkout.cart.index')
                ->with('error', 'PayTR connection error.');
        }

        $result = $response->json();

        if (! $response->successful() || ! is_array($result) || ($result['status'] ?? '') !== 'success' || empty($result['token'])) {
            logger()->error('PayTR get-token failed', [
                'status' => $response->status(),
                'reason' => is_array($result) ? ($result['reason'] ?? null) : $response->body(),
            ]);

            return redirect()->route('shop.checkout.cart.index')
                ->with('error', 'PayTR payment initialization failed.');
        }

        $token = $result['token'];

        Cache::put("paytr_pending_{$merchantOid}", [
            'merchant_oid' => $merchantOid,
            'cart_id'      => $cart->id,
            'amount'       => $paymentAmount,
        ], now()->addHours(2));

        session([
            'paytr_merchant_oid'     => $merchantOid,
            'payment_transaction_id' => $merchantOid,
        ]);

        return view('paytr::iframe', compact('token'));
    }

    /**
     * Handle PayTR server-to-server webhook callback.
     * PayTR expects plain-text "OK" (HTTP 200) on valid notifications.
     */
    public function callback(Request $request): Response
    {
        $merchantOid = (string) $request->input('merchant_oid', '');
        $status = (string) $request->input('status', '');
        $totalAmount = (string) $request->input('total_amount', '');
        $receivedHash = (string) $request->input('hash', '');

        $merchantKey = (string) $this->paytr->getMerchantKey();
        $merchantSalt = (string) $this->paytr->getMerchantSalt();

        if ($merchantOid === '' || $status === '' || $totalAmount === '' || $receivedHash === '') {
            return response('PAYTR notification failed: missing parameters', 400);
        }

        $expectedHash = base64_encode(
            hash_hmac('sha256', $merchantOid.$merchantSalt.$status.$totalAmount, $merchantKey, true)
        );

        if (! hash_equals($expectedHash, $receivedHash)) {
            logger()->warning('PayTR callback rejected: bad hash', [
                'merchant_oid' => $merchantOid,
            ]);

            return response('PAYTR notification failed: bad hash', 400);
        }

        $lock = Cache::lock("paytr_order_{$merchantOid}", 30);

        if (! $lock->get()) {
            return response('LOCKED', 503);
        }

        try {
            if (Cache::get("paytr_completed_{$merchantOid}")) {
                return response('OK', 200);
            }

            $pending = Cache::get("paytr_pending_{$merchantOid}");

            if ($status !== 'success') {
                Cache::forget("paytr_pending_{$merchantOid}");
                Cache::put("paytr_failed_{$merchantOid}", true, now()->addHours(2));

                return response('OK', 200);
            }

            if (! is_array($pending) || empty($pending['cart_id'])) {
                logger()->warning('PayTR callback received for unknown pending transaction', [
                    'merchant_oid' => $merchantOid,
                ]);

                return response('OK', 200);
            }

            if ((int) $totalAmount < (int) $pending['amount']) {
                logger()->warning('PayTR callback amount mismatch', [
                    'merchant_oid' => $merchantOid,
                    'received'     => (int) $totalAmount,
                    'expected'     => (int) $pending['amount'],
                ]);

                return response('PAYTR notification failed: amount mismatch', 400);
            }

            $cart = CartModel::with([
                'items', 'items.children', 'items.product',
                'billing_address', 'shipping_address',
                'shipping_rates', 'payment', 'channel', 'customer',
            ])->find($pending['cart_id']);

            if (! $cart) {
                return response('OK', 200);
            }

            $data = (new OrderResource($cart))->jsonSerialize();

            $order = $this->orderRepository->create($data);

            $this->savePaymentTransactionId($order['id'], $merchantOid);

            if ($order->canInvoice()) {
                $this->invoiceRepository->create($this->prepareInvoiceData($order));
            }

            $cart->update(['is_active' => false]);

            Cache::put("paytr_completed_{$merchantOid}", $order->id, now()->addHours(2));
            Cache::forget("paytr_pending_{$merchantOid}");

            return response('OK', 200);
        } catch (\Throwable $e) {
            report($e);

            return response('ERROR', 500);
        } finally {
            $lock->release();
        }
    }

    /**
     * Redirect customer to checkout success only after PayTR webhook verification.
     */
    public function success(): RedirectResponse
    {
        $merchantOid = (string) session('paytr_merchant_oid', '');

        if ($merchantOid === '') {
            return redirect()->route('shop.checkout.cart.index')
                ->with('error', 'PayTR payment session not found.');
        }

        // Wait briefly in case browser redirect arrives slightly before PayTR's server-to-server webhook.
        $orderId = null;
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $orderId = Cache::get("paytr_completed_{$merchantOid}");

            if ($orderId || Cache::get("paytr_failed_{$merchantOid}")) {
                break;
            }

            usleep(500000);
        }

        if (! $orderId) {
            return redirect()->route('shop.checkout.cart.index')
                ->with('error', 'PayTR payment could not be verified yet. Please contact support if charged.');
        }

        Cart::deActivateCart();
        session()->forget(['paytr_merchant_oid', 'payment_transaction_id']);
        session()->flash('order_id', $orderId);

        return redirect()->route('shop.checkout.onepage.success');
    }

    /**
     * Redirect to the cart page with error message.
     */
    public function failure(): RedirectResponse
    {
        session()->forget(['paytr_merchant_oid', 'payment_transaction_id']);
        session()->flash('error', 'PayTR payment was either cancelled or the transaction failed.');

        return redirect()->route('shop.checkout.cart.index');
    }

    /**
     * Prepares order's invoice data for creation.
     */
    protected function prepareInvoiceData($order): array
    {
        $invoiceData = [
            'order_id' => $order->id,
            'invoice'  => ['items' => []],
        ];

        foreach ($order->items as $item) {
            $invoiceData['invoice']['items'][$item->id] = $item->qty_to_invoice;
        }

        return $invoiceData;
    }

    /**
     * Saves the payment transaction ID to the database.
     */
    protected function savePaymentTransactionId(int $orderId, string $merchantOid): void
    {
        OrderPayment::where('order_id', $orderId)->update([
            'additional' => json_encode(['order_id' => $merchantOid]),
        ]);
    }
}
