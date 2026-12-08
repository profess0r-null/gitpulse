<?php
declare(strict_types=1);

/**
 * GitPulse — Localhost GitHub Analytics Backend
 * Author: Sakibul Hasan Talukder (profess0r.null)
 * License: MIT
 */

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

// Localhost-only guard
$remoteAddr = (string)($_SERVER['REMOTE_ADDR'] ?? '');
if (!in_array($remoteAddr, ['127.0.0.1', '::1', 'localhost'], true)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'GitPulse is restricted to localhost access only.']);
    exit;
}

if (!function_exists('curl_init')) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'PHP cURL extension is required. Enable extension=curl in php.ini.']);
    exit;
}

$dataDir = __DIR__ . '/data';
if (!is_dir($dataDir)) {
    @mkdir($dataDir, 0755, true);
}

$configFile = $dataDir . '/config.local.json';
$cacheFile = $dataDir . '/cache.local.json';
$historyFile = $dataDir . '/history.local.json';

function loadJson(string $path, array $default = []): array {
    if (!is_file($path)) return $default;
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') return $default;
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $default;
}

function saveJson(string $path, array $data): void {
    @file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

function ghRequest(string $url, string $token = '', string $accept = 'application/vnd.github+json'): array {
    $ch = curl_init($url);
    $headers = [
        'Accept: ' . $accept,
        'User-Agent: GitPulse-Local-Analytics',
        'X-GitHub-Api-Version: 2022-11-28',
    ];
    if ($token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HEADER => true,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    if ($raw === false) {
        return ['status' => 0, 'error' => $err ?: 'cURL error', 'data' => null, 'headers' => []];
    }

    $rawHeaders = substr($raw, 0, $headerSize);
    $body = substr($raw, $headerSize);
    $parsedHeaders = [];
    foreach (explode("\r\n", $rawHeaders) as $line) {
        if (strpos($line, ':') !== false) {
            [$k, $v] = explode(':', $line, 2);
            $parsedHeaders[strtolower(trim($k))] = trim($v);
        }
    }

    return [
        'status' => $status,
        'data' => json_decode($body, true),
        'headers' => $parsedHeaders,
    ];
}

function ghMultiGet(array $requests, string $token = ''): array {
    $results = [];
    $chunks = array_chunk($requests, 20, true);

    foreach ($chunks as $chunk) {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($chunk as $key => $spec) {
            $url = is_array($spec) ? (string)$spec['url'] : (string)$spec;
            $accept = is_array($spec) && !empty($spec['accept'])
                ? (string)$spec['accept']
                : 'application/vnd.github+json';
            $ch = curl_init($url);
            $headers = [
                'Accept: ' . $accept,
                'User-Agent: GitPulse-Local-Analytics',
                'X-GitHub-Api-Version: 2022-11-28',
            ];
            if ($token !== '') {
                $headers[] = 'Authorization: Bearer ' . $token;
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$key] = $ch;
        }

        do {
            $execStatus = curl_multi_exec($mh, $active);
            if ($active) {
                curl_multi_select($mh, 0.25);
            }
        } while ($active && $execStatus === CURLM_OK);

        foreach ($handles as $key => $ch) {
            $body = curl_multi_getcontent($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $results[$key] = [
                'status' => $status,
                'data' => is_string($body) ? json_decode($body, true) : null,
            ];
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
    }

    return $results;
}

$action = (string)($_GET['action'] ?? 'stats');

// Save / clear GitHub PAT token or username
if ($action === 'save_token' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode((string)file_get_contents('php://input'), true);
    $token = trim((string)($input['token'] ?? ''));
    $username = trim((string)($input['username'] ?? ''));
    $username = ltrim($username, '@');

    if ($token !== '') {
        $check = ghRequest('https://api.github.com/user', $token);
        if ($check['status'] !== 200 || !is_array($check['data']) || empty($check['data']['login'])) {
            $msg = is_array($check['data']) && !empty($check['data']['message'])
                ? (string)$check['data']['message']
                : 'Invalid GitHub token (HTTP ' . $check['status'] . ')';
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => $msg]);
            exit;
        }
        $username = (string)$check['data']['login'];
    } elseif ($username !== '' && !preg_match('/^[a-zA-Z0-9-]{1,39}$/', $username)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid GitHub username format.']);
        exit;
    }

    saveJson($configFile, [
        'token' => $token,
        'username' => $username,
        'updated_at' => gmdate('c'),
    ]);
    @unlink($cacheFile);

    echo json_encode([
        'ok' => true,
        'has_token' => $token !== '',
        'username' => $username,
    ]);
    exit;
}

if ($action === 'status') {
    $cfg = loadJson($configFile, ['token' => '', 'username' => '']);
    echo json_encode([
        'ok' => true,
        'has_token' => !empty($cfg['token']),
        'username' => (string)($cfg['username'] ?? ''),
        'needs_setup' => empty($cfg['token']) && empty($cfg['username']),
    ]);
    exit;
}

// Fetch full analytics
$cfg = loadJson($configFile, ['token' => '', 'username' => '']);
$token = trim((string)($cfg['token'] ?? ''));
$username = trim((string)($cfg['username'] ?? ''));
$force = isset($_GET['force']) && $_GET['force'] === '1';

// First-run onboarding state for fresh users
if ($token === '' && $username === '') {
    echo json_encode([
        'ok' => true,
        'needs_setup' => true,
        'has_token' => false,
    ]);
    exit;
}

if (!$force && is_file($cacheFile)) {
    $cached = loadJson($cacheFile);
    if (!empty($cached['fetched_ts']) && (time() - (int)$cached['fetched_ts']) < 300 && isset($cached['popular_paths'])) {
        $cached['from_cache'] = true;
        echo json_encode($cached);
        exit;
    }
}

// 1. Profile
$userUrl = $token !== ''
    ? 'https://api.github.com/user'
    : 'https://api.github.com/users/' . rawurlencode($username);
$userRes = ghRequest($userUrl, $token);

if ($userRes['status'] !== 200 || !is_array($userRes['data'])) {
    $errMsg = is_array($userRes['data']) && !empty($userRes['data']['message'])
        ? (string)$userRes['data']['message']
        : 'GitHub API error (HTTP ' . $userRes['status'] . ')';
    http_response_code($userRes['status'] ?: 502);
    echo json_encode([
        'ok' => false,
        'has_token' => $token !== '',
        'username' => $username,
        'error' => $errMsg,
        'rate_remaining' => $userRes['headers']['x-ratelimit-remaining'] ?? null,
    ]);
    exit;
}

$user = $userRes['data'];
$login = (string)($user['login'] ?? $username);

// 2. Fetch all owned repos with pagination (up to 500 repos)
$rawRepos = [];
for ($page = 1; $page <= 5; $page++) {
    $reposUrl = $token !== ''
        ? "https://api.github.com/user/repos?affiliation=owner&per_page=100&sort=updated&page={$page}"
        : 'https://api.github.com/users/' . rawurlencode($login) . "/repos?type=owner&per_page=100&sort=updated&page={$page}";
    $reposRes = ghRequest($reposUrl, $token);
    if ($reposRes['status'] !== 200 || !is_array($reposRes['data']) || empty($reposRes['data'])) {
        break;
    }
    $rawRepos = array_merge($rawRepos, $reposRes['data']);
    if (count($reposRes['data']) < 100) {
        break;
    }
}

// 3. Parallel fetch releases, stargazers, forks, traffic, followers, issues, events
$multiReqs = [
    'global::followers' => $token !== ''
        ? 'https://api.github.com/user/followers?per_page=100'
        : 'https://api.github.com/users/' . rawurlencode($login) . '/followers?per_page=100',
    'global::events' => 'https://api.github.com/users/' . rawurlencode($login) . '/events?per_page=25',
];
if ($token !== '') {
    $multiReqs['global::issues'] = 'https://api.github.com/issues?filter=all&state=open&per_page=30';
}

foreach ($rawRepos as $r) {
    $name = (string)$r['name'];
    $full = (string)$r['full_name'];
    $stars = (int)($r['stargazers_count'] ?? 0);
    $forks = (int)($r['forks_count'] ?? 0);

    $multiReqs["rel::$name"] = "https://api.github.com/repos/{$full}/releases?per_page=30";

    if ($stars > 0) {
        $multiReqs["stars::$name"] = [
            'url' => "https://api.github.com/repos/{$full}/stargazers?per_page=30",
            'accept' => 'application/vnd.github.star+json',
        ];
    }
    if ($forks > 0) {
        $multiReqs["forks::$name"] = "https://api.github.com/repos/{$full}/forks?per_page=20&sort=newest";
    }
    if ($token !== '') {
        $multiReqs["views::$name"] = "https://api.github.com/repos/{$full}/traffic/views";
        $multiReqs["clones::$name"] = "https://api.github.com/repos/{$full}/traffic/clones";
        $multiReqs["refs::$name"] = "https://api.github.com/repos/{$full}/traffic/popular/referrers";
        $multiReqs["paths::$name"] = "https://api.github.com/repos/{$full}/traffic/popular/paths";
    }
}

$multiData = ghMultiGet($multiReqs, $token);

// Load persistent local history
$history = loadJson($historyFile, ['owner' => $login, 'daily' => [], 'asset_peaks' => [], 'followers_seen' => []]);
if (!empty($history['owner']) && strtolower((string)$history['owner']) !== strtolower($login)) {
    // Switched GitHub account: reset history cleanly for new user
    $history = ['owner' => $login, 'daily' => [], 'asset_peaks' => [], 'followers_seen' => []];
}
$history['owner'] = $login;
$assetPeaks = is_array($history['asset_peaks'] ?? null) ? $history['asset_peaks'] : [];
$prevFollowers = is_array($history['followers_seen'] ?? null) ? $history['followers_seen'] : [];

$reposOut = [];
$totals = [
    'repos' => count($rawRepos),
    'public_repos' => 0,
    'private_repos' => 0,
    'stars' => 0,
    'forks' => 0,
    'watchers' => 0,
    'open_issues' => 0,
    'downloads' => 0,
    'views_14d' => 0,
    'uniques_14d' => 0,
    'clones_14d' => 0,
    'unique_cloners_14d' => 0,
    'total_size_kb' => 0,
];

$dailyViewsMap = [];
$dailyClonesMap = [];
$referrersMap = [];
$pathsList = [];
$languagesMap = [];
$allStargazers = [];
$allForks = [];

foreach ($rawRepos as $r) {
    $name = (string)$r['name'];
    $isPrivate = !empty($r['private']);
    if ($isPrivate) $totals['private_repos']++;
    else $totals['public_repos']++;

    $stars = (int)($r['stargazers_count'] ?? 0);
    $forks = (int)($r['forks_count'] ?? 0);
    $watchers = (int)($r['watchers_count'] ?? 0);
    $issues = (int)($r['open_issues_count'] ?? 0);
    $sizeKb = (int)($r['size'] ?? 0);
    $lang = (string)($r['language'] ?? 'Other');

    $totals['stars'] += $stars;
    $totals['forks'] += $forks;
    $totals['watchers'] += $watchers;
    $totals['open_issues'] += $issues;
    $totals['total_size_kb'] += $sizeKb;
    if ($lang !== '' && $lang !== 'Other') {
        $languagesMap[$lang] = ($languagesMap[$lang] ?? 0) + 1;
    }

    // Releases
    $relRes = $multiData["rel::$name"]['data'] ?? [];
    $repoDownloads = 0;
    $releasesSummary = [];
    if (is_array($relRes)) {
        foreach ($relRes as $rel) {
            if (!is_array($rel)) continue;
            $assetsOut = [];
            $relDl = 0;
            foreach (($rel['assets'] ?? []) as $asset) {
                $aid = (string)($asset['id'] ?? '');
                $dl = (int)($asset['download_count'] ?? 0);
                if ($aid !== '') {
                    $assetPeaks[$aid] = max((int)($assetPeaks[$aid] ?? 0), $dl);
                }
                $relDl += $dl;
                $assetsOut[] = [
                    'name' => (string)($asset['name'] ?? ''),
                    'downloads' => $dl,
                    'size' => (int)($asset['size'] ?? 0),
                ];
            }
            $repoDownloads += $relDl;
            $releasesSummary[] = [
                'tag' => (string)($rel['tag_name'] ?? ''),
                'name' => (string)($rel['name'] ?? $rel['tag_name'] ?? ''),
                'published_at' => (string)($rel['published_at'] ?? ''),
                'downloads' => $relDl,
                'assets' => $assetsOut,
            ];
        }
    }
    $totals['downloads'] += $repoDownloads;

    // Stargazers
    $repoStargazers = [];
    $stRes = $multiData["stars::$name"]['data'] ?? [];
    if (is_array($stRes)) {
        foreach ($stRes as $st) {
            if (!is_array($st) || empty($st['user']['login'])) continue;
            $item = [
                'login' => (string)$st['user']['login'],
                'avatar' => (string)($st['user']['avatar_url'] ?? ''),
                'html_url' => (string)($st['user']['html_url'] ?? ''),
                'repo' => $name,
                'starred_at' => (string)($st['starred_at'] ?? ''),
            ];
            $repoStargazers[] = $item;
            $allStargazers[] = $item;
        }
    }

    // Forks
    $fkRes = $multiData["forks::$name"]['data'] ?? [];
    if (is_array($fkRes)) {
        foreach ($fkRes as $fk) {
            if (!is_array($fk) || empty($fk['owner']['login'])) continue;
            $allForks[] = [
                'repo' => $name,
                'owner' => (string)$fk['owner']['login'],
                'avatar' => (string)($fk['owner']['avatar_url'] ?? ''),
                'html_url' => (string)($fk['html_url'] ?? ''),
                'created_at' => (string)($fk['created_at'] ?? ''),
                'pushed_at' => (string)($fk['pushed_at'] ?? ''),
                'stars' => (int)($fk['stargazers_count'] ?? 0),
            ];
        }
    }

    // Traffic Views
    $views14 = 0;
    $uniques14 = 0;
    $repoDailyViews = [];
    $vRes = $multiData["views::$name"]['data'] ?? null;
    if (is_array($vRes) && isset($vRes['count'])) {
        $views14 = (int)$vRes['count'];
        $uniques14 = (int)($vRes['uniques'] ?? 0);
        foreach (($vRes['views'] ?? []) as $pt) {
            $day = substr((string)($pt['timestamp'] ?? ''), 0, 10);
            if ($day === '') continue;
            $c = (int)($pt['count'] ?? 0);
            $u = (int)($pt['uniques'] ?? 0);
            $repoDailyViews[] = ['date' => $day, 'count' => $c, 'uniques' => $u];
            if (!isset($dailyViewsMap[$day])) $dailyViewsMap[$day] = ['count' => 0, 'uniques' => 0];
            $dailyViewsMap[$day]['count'] += $c;
            $dailyViewsMap[$day]['uniques'] += $u;
        }
    }
    $totals['views_14d'] += $views14;
    $totals['uniques_14d'] += $uniques14;

    // Traffic Clones
    $clones14 = 0;
    $uniqueCloners14 = 0;
    $cRes = $multiData["clones::$name"]['data'] ?? null;
    if (is_array($cRes) && isset($cRes['count'])) {
        $clones14 = (int)$cRes['count'];
        $uniqueCloners14 = (int)($cRes['uniques'] ?? 0);
        foreach (($cRes['clones'] ?? []) as $pt) {
            $day = substr((string)($pt['timestamp'] ?? ''), 0, 10);
            if ($day === '') continue;
            $c = (int)($pt['count'] ?? 0);
            $u = (int)($pt['uniques'] ?? 0);
            if (!isset($dailyClonesMap[$day])) $dailyClonesMap[$day] = ['count' => 0, 'uniques' => 0];
            $dailyClonesMap[$day]['count'] += $c;
            $dailyClonesMap[$day]['uniques'] += $u;
        }
    }
    $totals['clones_14d'] += $clones14;
    $totals['unique_cloners_14d'] += $uniqueCloners14;

    // Referrers
    $repoRefs = [];
    $refRes = $multiData["refs::$name"]['data'] ?? null;
    if (is_array($refRes)) {
        foreach ($refRes as $rf) {
            if (!is_array($rf) || empty($rf['referrer'])) continue;
            $host = (string)$rf['referrer'];
            $c = (int)($rf['count'] ?? 0);
            $u = (int)($rf['uniques'] ?? 0);
            $repoRefs[] = ['referrer' => $host, 'count' => $c, 'uniques' => $u];
            if (!isset($referrersMap[$host])) $referrersMap[$host] = ['referrer' => $host, 'count' => 0, 'uniques' => 0];
            $referrersMap[$host]['count'] += $c;
            $referrersMap[$host]['uniques'] += $u;
        }
    }

    // Popular Paths
    $repoPaths = [];
    $pRes = $multiData["paths::$name"]['data'] ?? null;
    if (is_array($pRes)) {
        foreach ($pRes as $pp) {
            if (!is_array($pp) || empty($pp['path'])) continue;
            $entry = [
                'repo' => $name,
                'path' => (string)$pp['path'],
                'title' => (string)($pp['title'] ?? $pp['path']),
                'count' => (int)($pp['count'] ?? 0),
                'uniques' => (int)($pp['uniques'] ?? 0),
            ];
            $repoPaths[] = $entry;
            $pathsList[] = $entry;
        }
    }

    $reposOut[] = [
        'name' => $name,
        'full_name' => (string)$r['full_name'],
        'html_url' => (string)$r['html_url'],
        'description' => (string)($r['description'] ?? ''),
        'private' => $isPrivate,
        'fork' => !empty($r['fork']),
        'language' => $lang,
        'stars' => $stars,
        'forks' => $forks,
        'watchers' => $watchers,
        'open_issues' => $issues,
        'size_kb' => $sizeKb,
        'pushed_at' => (string)($r['pushed_at'] ?? ''),
        'updated_at' => (string)($r['updated_at'] ?? ''),
        'downloads' => $repoDownloads,
        'releases_count' => count($releasesSummary),
        'releases' => $releasesSummary,
        'views_14d' => $views14,
        'uniques_14d' => $uniques14,
        'clones_14d' => $clones14,
        'unique_cloners_14d' => $uniqueCloners14,
        'daily_views' => $repoDailyViews,
        'referrers' => $repoRefs,
        'popular_paths' => $repoPaths,
        'stargazers' => $repoStargazers,
    ];
}

// Followers + diff
$rawFollowers = $multiData['global::followers']['data'] ?? [];
$followersOut = [];
$currentFollowerLogins = [];
if (is_array($rawFollowers)) {
    foreach ($rawFollowers as $fl) {
        if (!is_array($fl) || empty($fl['login'])) continue;
        $flLogin = (string)$fl['login'];
        $currentFollowerLogins[] = $flLogin;
        $followersOut[] = [
            'login' => $flLogin,
            'avatar' => (string)($fl['avatar_url'] ?? ''),
            'html_url' => (string)($fl['html_url'] ?? ''),
            'is_new' => !empty($prevFollowers) && !in_array($flLogin, $prevFollowers, true),
        ];
    }
}
$unfollowed = !empty($prevFollowers)
    ? array_values(array_diff($prevFollowers, $currentFollowerLogins))
    : [];

// Open Issues & PRs
$rawIssues = $multiData['global::issues']['data'] ?? [];
$openIssuesOut = [];
if (is_array($rawIssues)) {
    foreach ($rawIssues as $iss) {
        if (!is_array($iss) || empty($iss['title'])) continue;
        $openIssuesOut[] = [
            'title' => (string)$iss['title'],
            'number' => (int)($iss['number'] ?? 0),
            'is_pr' => isset($iss['pull_request']),
            'repo' => (string)($iss['repository']['name'] ?? ''),
            'user' => (string)($iss['user']['login'] ?? ''),
            'html_url' => (string)($iss['html_url'] ?? ''),
            'created_at' => (string)($iss['created_at'] ?? ''),
        ];
    }
}

// Recent Activity Events
$rawEvents = $multiData['global::events']['data'] ?? [];
$eventsOut = [];
if (is_array($rawEvents)) {
    foreach (array_slice($rawEvents, 0, 15) as $ev) {
        if (!is_array($ev) || empty($ev['type'])) continue;
        $type = (string)$ev['type'];
        $repoName = (string)($ev['repo']['name'] ?? '');
        $summary = str_replace('Event', '', $type);
        if ($type === 'PushEvent') {
            $cnt = count($ev['payload']['commits'] ?? []);
            $summary = $cnt > 0 ? "Pushed {$cnt} commit" . ($cnt === 1 ? '' : 's') : 'Pushed code';
        } elseif ($type === 'ReleaseEvent') {
            $tag = (string)($ev['payload']['release']['tag_name'] ?? '');
            $summary = "Published release {$tag}";
        } elseif ($type === 'CreateEvent') {
            $summary = 'Created ' . (string)($ev['payload']['ref_type'] ?? 'ref');
        } elseif ($type === 'WatchEvent') {
            $summary = 'Starred repository';
        } elseif ($type === 'IssuesEvent') {
            $summary = ucfirst((string)($ev['payload']['action'] ?? 'updated')) . ' issue';
        }
        $eventsOut[] = [
            'type' => $type,
            'summary' => $summary,
            'repo' => $repoName,
            'created_at' => (string)($ev['created_at'] ?? ''),
        ];
    }
}

// Sort timelines & lists
$allDays = array_unique(array_merge(array_keys($dailyViewsMap), array_keys($dailyClonesMap)));
sort($allDays);
$timeline = [];
foreach ($allDays as $day) {
    $timeline[] = [
        'date' => $day,
        'views' => $dailyViewsMap[$day]['count'] ?? 0,
        'unique_views' => $dailyViewsMap[$day]['uniques'] ?? 0,
        'clones' => $dailyClonesMap[$day]['count'] ?? 0,
        'unique_clones' => $dailyClonesMap[$day]['uniques'] ?? 0,
    ];
}

usort($referrersMap, fn($a, $b) => $b['count'] <=> $a['count']);
$topReferrers = array_slice($referrersMap, 0, 12);

usort($pathsList, fn($a, $b) => $b['count'] <=> $a['count']);
$topPaths = array_slice($pathsList, 0, 15);

usort($allStargazers, fn($a, $b) => strcmp($b['starred_at'], $a['starred_at']));
$recentStargazers = array_slice($allStargazers, 0, 30);

usort($allForks, fn($a, $b) => strcmp($b['created_at'], $a['created_at']));
arsort($languagesMap);

// Save today's snapshot in local history.local.json
$today = gmdate('Y-m-d');
$history['daily'][$today] = [
    'stars' => $totals['stars'],
    'downloads' => $totals['downloads'],
    'views_14d' => $totals['views_14d'],
    'clones_14d' => $totals['clones_14d'],
    'followers' => (int)($user['followers'] ?? 0),
    'repos' => $totals['repos'],
];
$history['asset_peaks'] = $assetPeaks;
if (!empty($currentFollowerLogins)) {
    $history['followers_seen'] = $currentFollowerLogins;
}
saveJson($historyFile, $history);

ksort($history['daily']);
$historySeries = [];
foreach ($history['daily'] as $day => $vals) {
    $historySeries[] = array_merge(['date' => $day], is_array($vals) ? $vals : []);
}

$response = [
    'ok' => true,
    'needs_setup' => false,
    'has_token' => $token !== '',
    'from_cache' => false,
    'fetched_ts' => time(),
    'fetched_at' => gmdate('c'),
    'rate_limit' => [
        'limit' => isset($userRes['headers']['x-ratelimit-limit']) ? (int)$userRes['headers']['x-ratelimit-limit'] : null,
        'remaining' => isset($userRes['headers']['x-ratelimit-remaining']) ? (int)$userRes['headers']['x-ratelimit-remaining'] : null,
    ],
    'profile' => [
        'login' => $login,
        'name' => (string)($user['name'] ?? $login),
        'avatar_url' => (string)($user['avatar_url'] ?? ''),
        'html_url' => (string)($user['html_url'] ?? ''),
        'followers' => (int)($user['followers'] ?? 0),
        'following' => (int)($user['following'] ?? 0),
        'public_repos' => (int)($user['public_repos'] ?? $totals['public_repos']),
    ],
    'totals' => $totals,
    'timeline' => $timeline,
    'history_series' => $historySeries,
    'history_days' => count($historySeries),
    'referrers' => $topReferrers,
    'popular_paths' => $topPaths,
    'languages' => $languagesMap,
    'stargazers' => $recentStargazers,
    'forks_list' => $allForks,
    'followers_list' => $followersOut,
    'unfollowed' => $unfollowed,
    'open_issues_list' => $openIssuesOut,
    'events' => $eventsOut,
    'repos' => $reposOut,
];

saveJson($cacheFile, $response);
echo json_encode($response);
