<?php
declare(strict_types=1);

use SignalOps\Status\Controllers\Ops\TunnelsController;

return [
    ['path' => '/ops/tunnels', 'handler' => [TunnelsController::class, 'index'], 'nav' => 'ops.tunnels', 'auth' => true],
];
