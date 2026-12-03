<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/php/bootstrap.php';

initializeApp(true);
fwrite(STDOUT, "MySQL schema is ready.\n");

