<?php

namespace App\Services;

use App\Support\StripeSessionData;

class StripeCheckoutFulfillmentService
{
    public function __construct(
        protected PointPurchasePaymentService $pointPurchases,
        protected AdPromotionPaymentService $adPromotions,
        protected IdentityVerificationPaymentService $identityVerifications,
        protected ServiceOrderWorkflowService $serviceOrders,
        protected ProviderSubscriptionService $subscriptions,
    ) {}

    public function fulfill(object|array $session): string
    {
        $metadata = StripeSessionData::metadata($session);
        $type = (string) ($metadata['type'] ?? '');

        if ($type === ToolDocumentCheckout::TYPE) {
            return app(ToolDocumentCheckout::class)->fulfill($session);
        }

        if ($type === 'service_order') {
            return $this->serviceOrders->markPaidFromCheckoutSession($session) ? 'processed' : 'ignored';
        }

        if ($type === ProviderSubscriptionService::PAYMENT_METHOD_CHECKOUT_TYPE) {
            $this->subscriptions->completePaymentMethodSession(is_array($session) ? (object) $session : $session);

            return 'processed';
        }

        if (in_array($type, ProviderSubscriptionService::CHECKOUT_TYPES, true)) {
            $this->subscriptions->completeCheckoutSession($session);

            return 'processed';
        }

        if ($type === ProviderSubscriptionService::ONE_TIME_CHECKOUT_TYPE) {
            // Accès Premium à paiement unique : rien n'est ouvert tant que la carte n'a pas été débitée.
            if (! StripeSessionData::isPaid($session)) {
                return 'ignored';
            }
            $this->subscriptions->completeOneTimeCheckoutSession(is_array($session) ? (object) $session : $session);

            return 'processed';
        }

        if ($type === 'points' || isset($metadata['product_key'])) {
            return $this->pointPurchases->fulfill($session)['status'];
        }

        if (in_array($type, ['ad_boost', 'bump', 'refresh', 'urgent'], true) || isset($metadata['package'])) {
            return $this->adPromotions->fulfill($session)['status'];
        }

        if ($type === 'identity_verification'
            || in_array($type, ['profile_verification', 'service_provider'], true)
            || isset($metadata['verification_id'])) {
            return $this->identityVerifications->fulfill($session)['status'];
        }

        return 'ignored';
    }
}
