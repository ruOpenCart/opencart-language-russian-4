<?php
/**
 * Русский перевод в Crowdin: загрузка исправлений и сверка с веткой форка.
 *
 *   php tools/crowdin.php status
 *       Проверяет токен, проект и ветку Crowdin.
 *   php tools/crowdin.php upload --since=<коммит> [--yes]
 *   php tools/crowdin.php upload <путь ru-ru> [<путь ru-ru> ...] [--yes]
 *       Загружает файлы ru-ru из рабочего дерева ветки OPENCART_BRANCH как одобренный
 *       перевод. --since берёт файлы ru-ru, изменённые после коммита. Без --yes только
 *       показывает, какой файл с каким исходником Crowdin сопоставлен.
 *   php tools/crowdin.php compare [--since=<коммит>]
 *       Сверяет перевод в Crowdin по ключам с ru-ru рабочего дерева. Код выхода 1,
 *       если значения расходятся. Без --since сверяет всю ветку по сборке выгрузки;
 *       Crowdin отдаёт прежнюю сборку, пока не заметит изменений, и загрузка перевода
 *       её не обновляет, поэтому печатается время сборки. С --since выгружает каждый
 *       файл ru-ru, изменённый после коммита, отдельно и без этого кэша — так
 *       проверяют только что загруженные правки.
 *
 * Настройки из .env в корне репозитория: CROWDIN_TOKEN, CROWDIN_PROJECT_ID,
 * OPENCART_REPO, OPENCART_BRANCH. Токен не печатается.
 */

$root = dirname(__DIR__);
$env = crowdinEnv($root . DIRECTORY_SEPARATOR . '.env');
$token = $env['CROWDIN_TOKEN'] ?? '';
$project = $env['CROWDIN_PROJECT_ID'] ?? '';
$repo = ($env['OPENCART_REPO'] ?? '') !== '' ? $env['OPENCART_REPO'] : dirname($root, 2);
$branch = ($env['OPENCART_BRANCH'] ?? '') !== '' ? $env['OPENCART_BRANCH'] : 'lang-v4';

if ($token === '' || !ctype_digit($project)) {
	crowdinFail('В .env нет CROWDIN_TOKEN или CROWDIN_PROJECT_ID. Как их получить, описано в RELEASE.md.');
}

if (!preg_match('#^[A-Za-z0-9][A-Za-z0-9._/\-]*$#', $branch)) {
	crowdinFail('Некорректное имя ветки OPENCART_BRANCH: ' . $branch);
}

$args = array_slice($argv, 1);
$command = array_shift($args) ?? '';
$api = 'https://api.crowdin.com/api/v2/projects/' . $project;

switch ($command) {
	case 'status':
		$info = crowdinJson('GET', $api, $token);
		$branchId = crowdinBranchId($api, $token, $branch);
		$files = crowdinSourceFiles($api, $token, $branchId, $branch);
		echo 'Проект: ' . $info['data']['name'] . ' (' . $info['data']['sourceLanguageId'] . ' → ' . implode(', ', $info['data']['targetLanguageIds']) . ')' . PHP_EOL;
		echo 'Ветка Crowdin: ' . $branch . ' (id ' . $branchId . '), исходных файлов: ' . count($files) . PHP_EOL;
		echo 'Рабочее дерево ветки: ' . crowdinWorktree($repo, $branch) . PHP_EOL;
		break;

	case 'upload':
		crowdinUpload($api, $token, $repo, $branch, $args);
		break;

	case 'compare':
		exit(crowdinCompare($api, $token, $repo, $branch, $args));

	default:
		fwrite(STDERR, "Команды: status, upload, compare. Подробности в начале tools/crowdin.php и в RELEASE.md.\n");
		exit(1);
}

function crowdinUpload(string $api, string $token, string $repo, string $branch, array $args): void {
	$worktree = crowdinWorktree($repo, $branch);
	$apply = false;
	$paths = [];

	foreach ($args as $arg) {
		if ($arg === '--yes') {
			$apply = true;
		} elseif (str_starts_with($arg, '--since=')) {
			$paths = array_merge($paths, crowdinChangedFiles($worktree, substr($arg, strlen('--since='))));
		} elseif (str_starts_with($arg, '-')) {
			crowdinFail('Неизвестный аргумент: ' . $arg);
		} else {
			$paths[] = str_replace('\\', '/', $arg);
		}
	}

	$paths = array_values(array_unique($paths));

	if (!$paths) {
		crowdinFail('Нет файлов ru-ru для загрузки. Укажите --since=<коммит> или пути вида upload/admin/language/ru-ru/....');
	}

	$branchId = crowdinBranchId($api, $token, $branch);
	$sources = crowdinSourceFiles($api, $token, $branchId, $branch);
	$done = 0;
	$skipped = 0;
	$failed = 0;

	foreach ($paths as $path) {
		if (!preg_match('#^upload/.+/language/ru-ru/.+\.php$#', $path) || str_contains($path, '..')) {
			echo 'пропущен, не файл ru-ru: ' . $path . PHP_EOL;
			$skipped++;
			continue;
		}

		$source = preg_replace('#/language/ru-ru/#', '/language/en-gb/', $path, 1);

		if (!isset($sources[$source])) {
			echo 'пропущен, в Crowdin нет исходника ' . $source . ': ' . $path . PHP_EOL;
			$skipped++;
			continue;
		}

		$file = $worktree . '/' . $path;

		if (!is_file($file)) {
			echo 'пропущен, файла нет в рабочем дереве: ' . $path . PHP_EOL;
			$skipped++;
			continue;
		}

		if (!$apply) {
			echo 'будет загружен в файл ' . $sources[$source] . ': ' . $path . PHP_EOL;
			$done++;
			continue;
		}

		$storage = crowdinJson('POST', 'https://api.crowdin.com/api/v2/storages', $token, file_get_contents($file), [
			'Content-Type: application/octet-stream',
			'Crowdin-API-FileName: ' . rawurlencode(basename($path)),
		]);
		[$code, $result] = crowdinRequest('POST', $api . '/translations/ru', $token, json_encode([
			'storageId'           => $storage['data']['id'],
			'fileId'              => $sources[$source],
			'importEqSuggestions' => true,
			'autoApproveImported' => true,
		]), ['Content-Type: application/json']);

		if ($code >= 200 && $code < 300) {
			echo 'загружен: ' . $path . PHP_EOL;
			$done++;
		} else {
			echo 'ОШИБКА ' . $code . ': ' . $path . ' ' . $result . PHP_EOL;
			$failed++;
		}
	}

	echo ($apply ? 'Загружено' : 'К загрузке') . ": $done, пропущено: $skipped, ошибок: $failed." . ($apply ? '' : ' Для загрузки добавьте --yes.') . PHP_EOL;

	if ($failed) {
		exit(1);
	}
}

/** @return list<string> файлы ru-ru (пути от корня репозитория), изменённые после коммита, включая удалённые */
function crowdinChangedFiles(string $worktree, string $since): array {
	if (!preg_match('#^[A-Za-z0-9][A-Za-z0-9._/~^\-]*$#', $since)) {
		crowdinFail('Некорректный коммит в --since: ' . $since);
	}

	$paths = [];

	foreach (preg_split('/\R/', trim(crowdinGit($worktree, ['diff', '--name-only', $since, 'HEAD', '--', 'upload']))) as $line) {
		if (preg_match('#/language/ru-ru/.+\.php$#', $line)) {
			$paths[] = $line;
		}
	}

	return $paths;
}

function crowdinCompare(string $api, string $token, string $repo, string $branch, array $args): int {
	$worktree = crowdinWorktree($repo, $branch);
	$branchId = crowdinBranchId($api, $token, $branch);
	$since = null;

	foreach ($args as $arg) {
		if (str_starts_with($arg, '--since=')) {
			$since = substr($arg, strlen('--since='));
		} else {
			crowdinFail('Неизвестный аргумент: ' . $arg);
		}
	}

	if ($since !== null) {
		return crowdinCompareFiles($api, $token, $worktree, $branchId, $branch, crowdinChangedFiles($worktree, $since));
	}

	$build = crowdinJson('POST', $api . '/translations/builds', $token, json_encode([
		'branchId'          => $branchId,
		'targetLanguageIds' => ['ru'],
	]), ['Content-Type: application/json']);
	$buildId = $build['data']['id'];
	echo 'Сборка выгрузки ' . $buildId . ' от ' . $build['data']['createdAt'] . '. Если она старше последней загрузки перевода, Crowdin отдал прежнюю сборку: проверьте правки через --since.' . PHP_EOL;

	for ($attempt = 0; $attempt < 100; $attempt++) {
		$status = crowdinJson('GET', $api . '/translations/builds/' . $buildId, $token)['data']['status'];

		if ($status === 'finished') {
			break;
		}

		if ($status === 'failed' || $status === 'canceled') {
			crowdinFail('Сборка выгрузки в Crowdin завершилась со статусом ' . $status);
		}

		sleep(3);
	}

	$url = crowdinJson('GET', $api . '/translations/builds/' . $buildId . '/download', $token)['data']['url'];
	[$code, $zip] = crowdinRequest('GET', $url, null);

	if ($code !== 200) {
		crowdinFail('Не удалось скачать выгрузку: HTTP ' . $code);
	}

	$files = 0;
	$differences = [];

	// У каждого исходника свой шаблон выгрузки: ru-ru/, ru/, en-gb/ внутри ru/, а три файла
	// API уходят в api/sale/. Файл выгрузки сопоставляется с исходником по его шаблону.
	$patterns = crowdinExportPatterns($api, $token, $branchId, $branch);

	foreach (crowdinUnzip($zip) as $name => $content) {
		if (!str_ends_with($name, '.php')) {
			continue;
		}

		$source = null;

		foreach ($patterns as $sourcePath => $regex) {
			if (preg_match($regex, ltrim($name, '/'))) {
				$source = $sourcePath;
				break;
			}
		}

		// Часть файлов Crowdin выгружает не по своему шаблону, а по пути по умолчанию
		// (ru/upload/.../en-gb/...): тогда путь внутри language/<код>/ ведёт к исходнику.
		if ($source === null && preg_match('#upload/(extension/opencart/)?(admin|catalog|install)/language/[^/]+/(.+\.php)$#', $name, $match)) {
			$candidate = 'upload/' . $match[1] . $match[2] . '/language/en-gb/' . $match[3];

			if (isset($patterns[$candidate])) {
				$source = $candidate;
			}
		}

		if ($source === null) {
			$differences[$name][] = 'файл выгрузки не сопоставлен ни с одним исходником';
			continue;
		}

		$files++;
		crowdinDiffFile(preg_replace('#/language/en-gb/#', '/language/ru-ru/', $source, 1), $content, $worktree, $differences);
	}

	return crowdinReport($differences, $files, 'Выгрузка Crowdin против ветки ' . $branch);
}

/** @return array<string, string> путь исходника от корня репозитория => регулярное выражение пути в выгрузке */
function crowdinExportPatterns(string $api, string $token, int $branchId, string $branch): array {
	$patterns = [];

	for ($offset = 0; ; $offset += 500) {
		$page = crowdinJson('GET', $api . '/files?branchId=' . $branchId . '&recursion=1&limit=500&offset=' . $offset, $token);

		foreach ($page['data'] as $item) {
			$path = ltrim($item['data']['path'], '/');

			if (str_starts_with($path, $branch . '/')) {
				$path = substr($path, strlen($branch) + 1);
			}

			$pattern = ltrim((string)($item['data']['exportOptions']['exportPattern'] ?? ''), '/');

			if ($pattern === '') {
				continue;
			}

			$name = basename($path);
			$replace = [
				'%original_file_name%' => preg_quote($name, '#'),
				'%file_name%'          => preg_quote(pathinfo($name, PATHINFO_FILENAME), '#'),
				'%file_extension%'     => preg_quote(pathinfo($name, PATHINFO_EXTENSION), '#'),
				'%original_path%'      => preg_quote(dirname($path), '#'),
			];
			$regex = preg_quote($pattern, '#');

			foreach ($replace as $placeholder => $value) {
				$regex = str_replace(preg_quote($placeholder, '#'), $value, $regex);
			}

			// Код языка и прочие подстановки — один сегмент пути, ** — любой путь.
			$regex = preg_replace('#%[a-z_]+%#', '[^/]+', str_replace('\*\*', '.*', $regex));
			$patterns[$path] = '#^(?:[^/]+/)?' . $regex . '$#';
		}

		if (count($page['data']) < 500) {
			return $patterns;
		}
	}
}

/** Выгружает из Crowdin по одному файлу (без кэша сборки) и сверяет с рабочим деревом. */
function crowdinCompareFiles(string $api, string $token, string $worktree, int $branchId, string $branch, array $paths): int {
	$sources = crowdinSourceFiles($api, $token, $branchId, $branch);
	$files = 0;
	$differences = [];

	foreach ($paths as $path) {
		$source = preg_replace('#/language/ru-ru/#', '/language/en-gb/', $path, 1);

		if (!isset($sources[$source])) {
			// Удалённый файл или остаток без исходника: Crowdin его не выгружает
			continue;
		}

		$export = crowdinJson('POST', $api . '/translations/exports', $token, json_encode([
			'targetLanguageId' => 'ru',
			'fileIds'          => [$sources[$source]],
		]), ['Content-Type: application/json']);
		[$code, $content] = crowdinRequest('GET', $export['data']['url'], null);

		if ($code !== 200) {
			crowdinFail('Не удалось скачать перевод ' . $path . ': HTTP ' . $code);
		}

		$files++;
		crowdinDiffFile($path, $content, $worktree, $differences);
	}

	return crowdinReport($differences, $files, 'Перевод в Crowdin против ветки ' . $branch . ' по изменённым файлам');
}

function crowdinDiffFile(string $relative, string $content, string $worktree, array &$differences): void {
	$local = $worktree . '/' . $relative;

	if (!is_file($local)) {
		$differences[$relative][] = 'файла нет в рабочем дереве';
		return;
	}

	$crowdin = crowdinLoadString($content);

	foreach (crowdinLoadFile($local) as $key => $value) {
		if (!array_key_exists($key, $crowdin)) {
			$differences[$relative][] = $key . ': нет в Crowdin';
		} elseif (crowdinNormalize($crowdin[$key]) !== crowdinNormalize($value)) {
			$differences[$relative][] = $key . ': в Crowdin ' . crowdinShort($crowdin[$key]) . ', в ветке ' . crowdinShort($value);
		}
	}
}

function crowdinReport(array $differences, int $files, string $title): int {
	foreach ($differences as $file => $items) {
		echo $file . PHP_EOL;

		foreach ($items as $item) {
			echo '  ' . $item . PHP_EOL;
		}
	}

	$count = array_sum(array_map('count', $differences));
	echo $title . ': файлов ' . $files . ', расхождений ' . $count . ' в ' . count($differences) . ' файлах.' . PHP_EOL;

	return $count ? 1 : 0;
}

function crowdinBranchId(string $api, string $token, string $branch): int {
	$result = crowdinJson('GET', $api . '/branches?name=' . rawurlencode($branch), $token);

	foreach ($result['data'] as $item) {
		if ($item['data']['name'] === $branch) {
			return (int)$item['data']['id'];
		}
	}

	crowdinFail('В проекте Crowdin нет ветки ' . $branch);
}

/** @return array<string, int> путь исходника от корня репозитория => id файла Crowdin */
function crowdinSourceFiles(string $api, string $token, int $branchId, string $branch): array {
	$files = [];

	for ($offset = 0; ; $offset += 500) {
		$page = crowdinJson('GET', $api . '/files?branchId=' . $branchId . '&recursion=1&limit=500&offset=' . $offset, $token);

		foreach ($page['data'] as $item) {
			$path = ltrim($item['data']['path'], '/');

			if (str_starts_with($path, $branch . '/')) {
				$path = substr($path, strlen($branch) + 1);
			}

			$files[$path] = (int)$item['data']['id'];
		}

		if (count($page['data']) < 500) {
			return $files;
		}
	}
}

function crowdinWorktree(string $repo, string $branch): string {
	$current = '';

	foreach (preg_split('/\R/', crowdinGit($repo, ['worktree', 'list', '--porcelain'])) as $line) {
		if (str_starts_with($line, 'worktree ')) {
			$current = substr($line, strlen('worktree '));
		}

		if ($line === 'branch refs/heads/' . $branch) {
			return rtrim(str_replace('\\', '/', $current), '/');
		}
	}

	crowdinFail('Ветка ' . $branch . ' не открыта ни в одном рабочем дереве форка ' . $repo . '. Создайте его: git worktree add ../opencart-' . $branch . ' ' . $branch);
}

function crowdinGit(string $dir, array $args): string {
	$command = array_merge(['git', '-C', $dir], $args);
	$process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

	if (!is_resource($process)) {
		crowdinFail('Не удалось запустить git');
	}

	$out = stream_get_contents($pipes[1]);
	$err = stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);

	if (proc_close($process) !== 0) {
		crowdinFail('git ' . implode(' ', $args) . ': ' . trim($err));
	}

	return (string)$out;
}

function crowdinJson(string $method, string $url, string $token, ?string $body = null, array $headers = []): array {
	[$code, $response] = crowdinRequest($method, $url, $token, $body, $headers);
	$data = json_decode($response, true);

	if ($code < 200 || $code >= 300 || !is_array($data)) {
		crowdinFail('Crowdin API ' . $method . ' ' . preg_replace('#^https://api\.crowdin\.com/api/v2#', '', $url) . ': HTTP ' . $code . ' ' . $response);
	}

	return $data;
}

/** @return array{0: int, 1: string} */
function crowdinRequest(string $method, string $url, ?string $token, ?string $body = null, array $headers = []): array {
	$curl = curl_init($url);

	if ($token !== null) {
		$headers[] = 'Authorization: Bearer ' . $token;
	}

	$options = [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_CUSTOMREQUEST  => $method,
		CURLOPT_HTTPHEADER     => $headers,
		CURLOPT_TIMEOUT        => 120,
		CURLOPT_FOLLOWLOCATION => true,
	];

	// Хранилище сертификатов системы: у PHP на Windows своего обычно нет, а антивирус
	// (Kaspersky) подписывает HTTPS своим корнем, который есть только в системе.
	if (defined('CURLSSLOPT_NATIVE_CA')) {
		$options[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
	}

	if ($body !== null) {
		$options[CURLOPT_POSTFIELDS] = $body;
	}

	curl_setopt_array($curl, $options);
	$response = curl_exec($curl);
	$code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
	$error = curl_error($curl);
	curl_close($curl);

	if ($response === false) {
		crowdinFail('Запрос к Crowdin не выполнен: ' . $error);
	}

	return [$code, (string)$response];
}

/** @return array<string, string> имя файла => содержимое; ZipArchive не нужен */
function crowdinUnzip(string $zip): array {
	$end = strrpos($zip, "PK\x05\x06");

	if ($end === false) {
		crowdinFail('Выгрузка Crowdin — не zip');
	}

	$eocd = unpack('Vsig/vdisk/vcdDisk/vdiskEntries/vtotal/VcdSize/VcdOffset', substr($zip, $end, 20));
	$offset = $eocd['cdOffset'];
	$files = [];

	for ($index = 0; $index < $eocd['total']; $index++) {
		$header = unpack('Vsig/vver/vneed/vflag/vmethod/vtime/vdate/Vcrc/Vcomp/Vuncomp/vnameLen/vextraLen/vcommentLen/vdisk/vinternal/Vexternal/Vlocal', substr($zip, $offset, 46));
		$name = substr($zip, $offset + 46, $header['nameLen']);
		$offset += 46 + $header['nameLen'] + $header['extraLen'] + $header['commentLen'];

		if (str_ends_with($name, '/')) {
			continue;
		}

		$local = unpack('Vsig/vver/vflag/vmethod/vtime/vdate/Vcrc/Vcomp/Vuncomp/vnameLen/vextraLen', substr($zip, $header['local'], 30));
		$data = substr($zip, $header['local'] + 30 + $local['nameLen'] + $local['extraLen'], $header['comp']);

		if ($header['method'] === 8) {
			$data = gzinflate($data);
		} elseif ($header['method'] !== 0) {
			crowdinFail('Неподдерживаемое сжатие в выгрузке: ' . $name);
		}

		$files[str_replace('\\', '/', $name)] = (string)$data;
	}

	return $files;
}

function crowdinLoadString(string $content): array {
	$file = tempnam(sys_get_temp_dir(), 'crowdin');
	file_put_contents($file, $content);
	$data = crowdinLoadFile($file);
	unlink($file);

	return $data;
}

function crowdinLoadFile(string $file): array {
	$_ = [];
	ob_start();

	try {
		include $file;
	} catch (ParseError $error) {
		ob_end_clean();
		crowdinFail('Файл фраз не разбирается PHP: ' . $file . ': ' . $error->getMessage());
	}

	ob_end_clean();

	return is_array($_) ? $_ : [];
}

/** Crowdin отдаёт многострочные фразы с LF, а в ветке они могут быть с CRLF. */
function crowdinNormalize($value) {
	return is_string($value) ? str_replace("\r\n", "\n", $value) : $value;
}

function crowdinShort($value): string {
	$text = is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE);

	return '«' . (mb_strlen($text) > 80 ? mb_substr($text, 0, 77) . '…' : $text) . '»';
}

function crowdinEnv(string $path): array {
	$env = [];

	if (!is_file($path)) {
		return $env;
	}

	foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('/^\s*([A-Z_]+)\s*=\s*(.*?)\s*$/', $line, $match)) {
			$env[$match[1]] = trim($match[2], "\"'");
		}
	}

	return $env;
}

function crowdinFail(string $message): never {
	fwrite(STDERR, $message . PHP_EOL);
	exit(1);
}
