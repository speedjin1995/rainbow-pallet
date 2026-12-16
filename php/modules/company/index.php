<?php
session_start();
require_once '../../db_connect.php';
require_once '../../classes/CompanyController.php';

if (!isset($_SESSION['id'])) {
    echo json_encode(['status' => 'failed', 'message' => 'Unauthorized']);
    exit();
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$controller = new CompanyController($db);

switch ($action) {
    case 'create':  $controller->create(); break;
    case 'update':  $controller->update(); break;
    case 'delete':  $controller->delete(); break;
    case 'get':     $controller->get(); break;
    case 'getAll':  $controller->getAll(); break;
    case 'upload':  $controller->upload(); break;
    case 'switch':  $controller->switchCompany(); break;
    case 'getDocumentNumbers':  $controller->getDocumentNumbers(); break;
    case 'saveDocumentNumbers': $controller->saveDocumentNumbers(); break;
    case 'getTableColumns':     $controller->getTableColumns(); break;
    case 'saveTableColumns':    $controller->saveTableColumns(); break;
    case 'getSqlSetup':         $controller->getSqlSetup(); break;
    case 'saveSqlSetup':        $controller->saveSqlSetup(); break;
    default:
        echo json_encode(['status' => 'failed', 'message' => 'Invalid action']);
}
?>
