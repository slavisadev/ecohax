<?php

namespace App\Shared;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HealthController
{
    /** /actuator/health is kept because nginx and the deploy script already probe it. */
    #[Route('/health', methods: ['GET'])]
    #[Route('/actuator/health', methods: ['GET'])]
    public function __invoke(Connection $db): Response
    {
        $db->fetchOne('select 1');

        return Json::ok(['status' => 'UP']);
    }
}
