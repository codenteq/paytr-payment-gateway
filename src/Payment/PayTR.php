<?php

namespace Webkul\PayTR\Payment;

use Illuminate\Support\Facades\Storage;
use Webkul\Payment\Payment\Payment;

class PayTR extends Payment
{
    /**
     * Payment method code
     *
     * @var string
     */
    protected $code = 'paytr';

    public function getRedirectUrl(): string
    {
        return route('paytr.redirect');
    }

    /**
     * Check if payment method is available.
     */
    public function isAvailable(): bool
    {
        return parent::isAvailable() && $this->hasValidCredentials();
    }

    /**
     * Get Merchant ID.
     */
    public function getMerchantId(): ?string
    {
        return $this->getConfigData('merchant_id') ?: config('services.paytr.merchant_id');
    }

    /**
     * Get Merchant Key.
     */
    public function getMerchantKey(): ?string
    {
        return $this->getConfigData('merchant_key') ?: config('services.paytr.merchant_key');
    }

    /**
     * Get Merchant Salt.
     */
    public function getMerchantSalt(): ?string
    {
        return $this->getConfigData('merchant_salt') ?: config('services.paytr.merchant_salt');
    }

    /**
     * Check if sandbox/test mode is enabled.
     */
    public function isSandbox(): bool
    {
        return (bool) $this->getConfigData('sandbox');
    }

    /**
     * Check if debug mode is enabled.
     */
    public function isDebugOn(): bool
    {
        return (bool) $this->getConfigData('debug_on');
    }

    /**
     * Validate merchant credentials.
     */
    public function hasValidCredentials(): bool
    {
        return ! empty($this->getMerchantId())
            && ! empty($this->getMerchantKey())
            && ! empty($this->getMerchantSalt());
    }

    /**
     * Returns payment method image.
     */
    public function getImage(): string
    {
        $url = $this->getConfigData('image');

        return $url ? Storage::url($url) : asset('vendor/paytr/images/paytr.svg');
    }
}
