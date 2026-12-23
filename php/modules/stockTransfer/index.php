<?php
session_start();
require_once '../../db_connect.php';
require_once '../../classes/StockTransferController.php';

$controller = new StockTransferController($db);
$action = $_POST['action'] ?? $_GET['action'] ?? 'filter';

switch ($action) {
    case 'filter':
        $controller->handleFilter();
        break;
    case 'getWeights':
        $controller->handleGetWeights();
        break;
    case 'export':
        $controller->handleExport();
        break;
    case 'post':
        $controller->handlePost();
        break;
    default:
        echo json_encode(['status' => 'failed', 'message' => 'Invalid action']);
}
?>
