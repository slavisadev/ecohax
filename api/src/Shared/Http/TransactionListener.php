<?php

namespace App\Shared\Http;

use Doctrine\DBAL\Connection;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Every state-changing API request runs in one database transaction: it commits when the response is a
 * success and rolls back on any error, so a request never leaves partial writes behind.
 */
final class TransactionListener
{
    private bool $open = false;
    /** Transactions that were already open when the request began (a test wraps each case in one). */
    private int $outer = 0;

    public function __construct(private readonly Connection $db)
    {
    }

    #[AsEventListener(KernelEvents::CONTROLLER, priority: -100)]
    public function begin(ControllerEvent $event): void
    {
        if ($event->isMainRequest() && !$event->getRequest()->isMethodSafe() && !$this->open) {
            $this->outer = $this->db->getTransactionNestingLevel();
            $this->db->beginTransaction();
            $this->open = true;
        }
    }

    #[AsEventListener(KernelEvents::EXCEPTION, priority: 100)]
    public function rollbackOnError(ExceptionEvent $event): void
    {
        $this->finish(false);
    }

    #[AsEventListener(KernelEvents::RESPONSE, priority: 100)]
    public function end(ResponseEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->finish($event->getResponse()->getStatusCode() < 400);
        }
    }

    private function finish(bool $commit): void
    {
        if (!$this->open) {
            return;
        }
        $this->open = false;
        while ($this->db->getTransactionNestingLevel() > $this->outer) {
            $commit ? $this->db->commit() : $this->db->rollBack();
        }
    }
}
