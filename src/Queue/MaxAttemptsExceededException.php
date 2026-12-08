<?php

declare(strict_types=1);

namespace River\Core\Queue;

use RuntimeException;

class MaxAttemptsExceededException extends RuntimeException {}
