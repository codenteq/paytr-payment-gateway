<?php

namespace Webkul\PayTR\Listeners;

use Illuminate\Support\Facades\Http;
use Webkul\PayTR\Payment\PayTR;

class Refund
{
    /**
     * Create a new listener instance.
     *
     * @return void
     */
    public function __construct(
        protected PayTR $paytr
    ) {
        //
    }

    /**
     * After refund is created.
     */
    public function afterCreated(\Webkul\Sales\Contracts\Refund $refund): void
    {
        $this->refundOrder($refund);
    }

    /**
     * Process refund via PayTR API.
     */
    public function refundOrder(\Webkul\Sales\Contracts\Refund $refund): void
    {
        $order = $refund->order;

        if (! $order || $order->payment?->method !== 'paytr') {
            return;
        }

        if ($refund->total_qty <= 0) {
            return;
        }

        $merchantId = (string) $this->paytr->getMerchantId();
        $merchantKey = (string) $this->paytr->getMerchantKey();
        $merchantSalt = (string) $this->paytr->getMerchantSalt();

        if ($merchantId === '' || $merchantKey === '' || $merchantSalt === '') {
            logger()->warning('PayTR refund skipped: missing credentials', ['order_id' => $order->id]);

            return;
        }

        $additional = $order->payment->additional;

        if (is_string($additional)) {
            $additional = json_decode($additional, true);
        }

        $merchantOid = is_array($additional) ? ($additional['order_id'] ?? null) : null;

        if (empty($merchantOid)) {
            logger()->warning('PayTR refund skipped: missing merchant_oid', ['order_id' => $order->id]);

            return;
        }

        $returnAmount = number_format((float) $refund->grand_total, 2, '.', '');
        $paytrToken = base64_encode(hash_hmac('sha256', $merchantId.$merchantOid.$returnAmount.$merchantSalt, $merchantKey, true));

        try {
            $response = Http::asForm()
                ->timeout(30)
                ->post('https://www.paytr.com/odeme/iade', [
                    'merchant_id'   => $merchantId,
                    'merchant_oid'  => $merchantOid,
                    'return_amount' => $returnAmount,
                    'paytr_token'   => $paytrToken,
                ]);

            $result = $response->json();

            if (! $response->successful() || ! is_array($result) || ($result['status'] ?? '') !== 'success') {
                logger()->error('PayTR refund failed', [
                    'order_id' => $order->id,
                    'status'   => $response->status(),
                    'response' => $result ?? $response->body(),
                ]);
            } else {
                logger()->info('PayTR refund succeeded', [
                    'order_id'     => $order->id,
                    'merchant_oid' => $merchantOid,
                ]);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
