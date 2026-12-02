<?php
require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/FaxogramGenerator.php';
require_auth();

$id = max(0, (int)($_GET['id'] ?? 0));
$outage = (new OutageRepository())->find($id);
if ($outage === null) {
    http_response_code(404);
    exit('Запись не найдена.');
}

$user = auth_user();
$signer = [
    'full_name' => (string)($user['full_name'] ?? ''),
    'position'  => OPERATOR_POSITION,
];
$st = Database::pdo()->prepare('SELECT full_name, position FROM accounts WHERE id = ? LIMIT 1');
$st->execute([(int)($user['id'] ?? 0)]);
$account = $st->fetch();
if ($account !== false) {
    if (trim((string)$account['full_name']) !== '') $signer['full_name'] = trim((string)$account['full_name']);
    if (trim((string)$account['position']) !== '') $signer['position'] = trim((string)$account['position']);
}

try {
    $docx = FaxogramGenerator::build($outage, $signer);
} catch (Throwable $error) {
    error_log('Faxogram generation failed: ' . $error->getMessage());
    http_response_code(500);
    exit('Не удалось сформировать факсограмму.');
}

$filename = 'faxogram_' . $id . '.docx';
$utf8Name = 'Факсограмма_' . $id . '.docx';

while (ob_get_level() > 0) ob_end_clean();
header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
header('Content-Disposition: attachment; filename="' . $filename . '"; filename*=UTF-8\'\'' . rawurlencode($utf8Name));
header('Content-Length: ' . strlen($docx));
header('Cache-Control: private, no-store, max-age=0');
echo $docx;
