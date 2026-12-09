<?php

declare(strict_types=1);

namespace Tests;

use River\Core\Testing\TestCase as BaseTestCase;

/**
 * Sve test pomoćne metode (get/post/actingAs/fakeMail/makeUser...) dolaze iz River\Core\Testing\TestCase.
 * Ovdje se samo podešava aplikacija: $host, $userModel.
 */
abstract class TestCase extends BaseTestCase
{
}
