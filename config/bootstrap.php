<?php

declare(strict_types=1);

define('DASHBOARD_ROOT', dirname(__DIR__));

require_once DASHBOARD_ROOT . '/config/config.php';
require_once DASHBOARD_ROOT . '/src/Database.php';
require_once DASHBOARD_ROOT . '/src/Helpers.php';
require_once DASHBOARD_ROOT . '/src/WorkflowEngine.php';
require_once DASHBOARD_ROOT . '/src/ApiClient.php';
require_once DASHBOARD_ROOT . '/src/DashboardService.php';
