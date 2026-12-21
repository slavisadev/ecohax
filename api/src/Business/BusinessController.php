<?php

namespace App\Business;

use App\Business\Input\FunnelEventInput;
use App\Business\Input\PilotRequestInput;
use App\Shared\Cursor;
use App\Shared\Json;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final class BusinessController
{
    public function __construct(private readonly BusinessService $business)
    {
    }

    #[Route('/api/v1/business/config', methods: ['GET'])]
    public function config(): Response
    {
        return Json::ok($this->business->config());
    }

    #[Route('/api/v1/business/pilot-requests', methods: ['POST'])]
    public function request(#[MapRequestPayload] PilotRequestInput $in, Request $http): Response
    {
        $this->business->request($in, $http);

        return Json::ok(['saved' => true], 201);
    }

    #[Route('/api/v1/business/events', methods: ['POST'])]
    public function track(#[MapRequestPayload] FunnelEventInput $in, Request $http): Response
    {
        $this->business->track($in->event, $http);

        return Json::noContent();
    }

    #[Route('/api/v1/admin/business/pilot-requests', methods: ['GET'])]
    public function adminRequests(#[MapQueryParameter] ?string $before = null, #[MapQueryParameter] ?string $limit = null): Response
    {
        return Json::ok($this->business->adminRequests(Cursor::before($before), Cursor::limit($limit)));
    }

    #[Route('/api/v1/admin/business/funnel', methods: ['GET'])]
    public function adminFunnel(#[MapQueryParameter] int $days = 30): Response
    {
        return Json::ok($this->business->adminFunnel($days));
    }
}
