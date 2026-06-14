<?php
declare(strict_types=1);

require __DIR__ . '/common.php';

require_admin_json();

$visits = read_visit_records();
$visits = array_values(array_filter($visits, static function (array $visit): bool {
    return !is_monitoring_visit($visit);
}));
$today = date('Y-m-d');
$todayCount = 0;
$uniqueVisitors = [];

foreach ($visits as $visit) {
    $ip = (string) ($visit['ip'] ?? 'unknown');
    $uniqueVisitors[$ip] = true;

    $time = (string) ($visit['time'] ?? '');
    if (strpos($time, $today) === 0) {
        $todayCount++;
    }
}

$visits = array_reverse($visits);
$visits = array_map(static function (array $visit): array {
    $visit['userAgentTranslated'] = translate_user_agent((string) ($visit['userAgent'] ?? ''));
    return $visit;
}, $visits);

json_response([
    'total' => count($visits),
    'unique' => count($uniqueVisitors),
    'today' => $todayCount,
    'visits' => $visits,
]);
