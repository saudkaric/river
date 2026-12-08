<?php

declare(strict_types=1);

namespace River\Core\Queue;

/**
 * Marker za listenere: klasa koja ovo implementira ne izvršava se u requestu nego ide u red.
 *
 * Opciono (javna svojstva): $queue, $connection, $delay, $tries, $backoff
 * Opciono (metoda):         failed($event, Throwable $e) kad se svi pokušaji iskoriste
 */
interface ShouldQueue {}
