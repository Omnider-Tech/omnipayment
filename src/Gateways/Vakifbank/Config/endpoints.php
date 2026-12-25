<?php

declare(strict_types=1);

$catalog = require dirname(__DIR__, 2) . '/PayFlex/Config/endpoints.php';

return $catalog['banks']['vakifbank'];
