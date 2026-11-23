<?php
declare(strict_types=1);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
    http_response_code(400);
    exit;
}
header('Location: /couple-delete.php?scope=admin&kind=moment&id=' . $id, true, 303);

