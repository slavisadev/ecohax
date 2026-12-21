<?php

namespace App\Billing;

use App\Billing\Input\SubscribeInput;
use App\Shared\ApiException;
use App\Shared\Cursor;
use App\Shared\Json;
use App\Shared\Security\AuthUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class BillingController
{
    private const int WEBHOOK_MAX_BYTES = 262144;

    public function __construct(private readonly BillingService $billing)
    {
    }

    #[Route('/api/v1/billing/plans', methods: ['GET'])]
    public function plans(): Response
    {
        return Json::ok($this->billing->publicPlans());
    }

    #[Route('/api/v1/me/billing', methods: ['GET'])]
    public function mine(#[CurrentUser] AuthUser $me): Response
    {
        return Json::ok($this->billing->view($me->id));
    }

    #[Route('/api/v1/me/billing/subscriptions', methods: ['POST'])]
    public function subscribe(#[CurrentUser] AuthUser $me, #[MapRequestPayload] SubscribeInput $in): Response
    {
        return Json::ok(['approveUrl' => $this->billing->subscribe($me->id, $in->plan)], 201);
    }

    #[Route('/api/v1/me/billing/sync', methods: ['POST'])]
    public function sync(#[CurrentUser] AuthUser $me): Response
    {
        return Json::ok($this->billing->sync($me->id));
    }

    #[Route('/api/v1/me/billing/cancel', methods: ['POST'])]
    public function cancel(#[CurrentUser] AuthUser $me): Response
    {
        return Json::ok($this->billing->cancel($me->id));
    }

    /**
     * PayPal repeats a delivery until the answer is 2xx, so only a handled or ignored event gets 200.
     * CsrfListener lets this path through without the CSRF header.
     */
    #[Route('/api/v1/billing/paypal/webhook', methods: ['POST'])]
    public function webhook(Request $request): Response
    {
        $raw = $request->getContent();
        if (\strlen($raw) > self::WEBHOOK_MAX_BYTES) {
            throw ApiException::badRequest('malformed_request', 'The request could not be read');
        }
        $this->billing->webhook([
            'auth_algo' => (string) $request->headers->get('PAYPAL-AUTH-ALGO', ''),
            'cert_url' => (string) $request->headers->get('PAYPAL-CERT-URL', ''),
            'transmission_id' => (string) $request->headers->get('PAYPAL-TRANSMISSION-ID', ''),
            'transmission_sig' => (string) $request->headers->get('PAYPAL-TRANSMISSION-SIG', ''),
            'transmission_time' => (string) $request->headers->get('PAYPAL-TRANSMISSION-TIME', ''),
        ], $raw);

        return Json::ok(['received' => true]);
    }

    #[Route('/api/v1/admin/billing/subscriptions', methods: ['GET'])]
    public function adminList(#[MapQueryParameter] ?string $before = null, #[MapQueryParameter] ?string $limit = null, #[MapQueryParameter] string $status = ''): Response
    {
        return Json::ok($this->billing->adminList(Cursor::before($before), Cursor::limit($limit), $status));
    }
}
