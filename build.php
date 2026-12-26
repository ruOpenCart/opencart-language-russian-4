<?php
/**
 * Собирает два архива в dist/:
 * ocn_language_russian.ocmod.zip — установка в уже установленный магазин;
 * ocn_language_russian.install.zip — файлы поверх дистрибутива до /install/.
 * Каркас берётся из этого репозитория, фразы — из ветки OpenCart через git archive
 * (рабочая ветка форка не переключается). SQL и язык мастера для второго архива
 * читаются из рабочего дерева этой ветки.
 *
 * php ocn/language/build.php [версия] [--version=версия] [--copy] [--tag=тег] [--check]
 * Версия с планом миграции читается из install.json и сверяется с ядром ветки OPENCART_BRANCH.
 * Без --copy и --tag меняются только два zip в dist/. --tag подразумевает --copy.
 * Перед сборкой фразы сверяются с OpenCart той же версии (check.php). --check только
 * проверяет и ничего не собирает; --tag с ошибками проверки не создаёт ни коммит, ни тег.
 * Справка: php ocn/language/build.php --help
 */

$scriptDir = realpath(__DIR__);

if ($scriptDir === false) {
	fwrite(STDERR, "Не удалось определить каталог скрипта.\n");
	exit(1);
}

require $scriptDir . DIRECTORY_SEPARATOR . 'check.php';

$requested = parseBuildArgs(scriptArgs());

$examplePath = $scriptDir . DIRECTORY_SEPARATOR . '.env.example';
$envPath = $scriptDir . DIRECTORY_SEPARATOR . '.env';

if (!is_file($examplePath)) {
	fail('Не найден ' . $examplePath);
}

$defaults = [
	'OPENCART_REPO'   => '',
	'OPENCART_BRANCH' => 'lang-v4',
	'PACKAGE_DIR'     => '',
	'CHECK_REFERENCE' => '',
];
$example = array_merge($defaults, parseEnvFile($examplePath));

if (!is_file($envPath)) {
	fwrite(STDERR, "Нет ocn/language/.env. Скопируйте .env.example в .env, чтобы задать пути.\n");
	fwrite(STDERR, "Сейчас используются значения по умолчанию из .env.example.\n");
	$config = $example;
} else {
	$config = array_merge($example, parseEnvFile($envPath));
}

$repo = trim((string)$config['OPENCART_REPO']);
$branch = trim((string)$config['OPENCART_BRANCH']);
$packageDir = trim((string)$config['PACKAGE_DIR']);

if ($repo === '') {
	$repo = dirname($scriptDir, 2);
}

if ($branch === '') {
	$branch = 'lang-v4';
}

if ($packageDir === '') {
	$packageDir = $scriptDir;
}

if (!preg_match('#^[A-Za-z0-9][A-Za-z0-9._/\-]*$#', $branch) || str_contains($branch, '..')) {
	fail('Некорректное имя ветки OPENCART_BRANCH: ' . $branch);
}

$repo = toAbsolute($repo);
$packageDir = toAbsolute($packageDir);

if (!is_dir($repo . DIRECTORY_SEPARATOR . '.git') && !is_file($repo . DIRECTORY_SEPARATOR . '.git')) {
	fail('OPENCART_REPO не является git-репозиторием: ' . $repo);
}

$packageRoot = packageRoot($packageDir);
$install = readInstall($packageRoot . DIRECTORY_SEPARATOR . 'install.json');
$core = opencartVersion($repo, $branch);
$version = $requested['version'] ?? $install['version'] ?? $core;
if (array_key_exists('ocn_schema', $install)) {
	$schema = $install['ocn_schema'];
	$pattern = '/^' . preg_quote($core, '/') . '\.RE([1-9][0-9]*)$/D';
	if (!is_string($version) || $version !== ($install['version'] ?? null) || !preg_match($pattern, $version, $target)) {
		fail('Версия с планом ocn_schema должна совпадать с install.json и иметь вид ' . $core . '.RE<номер>.');
	}
	if (!is_array($schema) || count($schema) !== 3 || ($schema['format'] ?? null) !== 1 || ($schema['tables'] ?? null) !== []
		|| empty($schema['from']) || !is_array($schema['from']) || !array_is_list($schema['from'])) {
		fail('Русификатор поддерживает ocn_schema формата 1 со списком from и пустым массивом tables.');
	}
	foreach ($schema['from'] as $source) {
		if (!is_string($source) || !preg_match($pattern, $source, $previous) || $previous[1] >= $target[1]) {
			fail('В ocn_schema.from допустимы только предыдущие выпуски русификатора для ' . $core);
		}
	}
}
$tag = $requested['tag'];
$copy = $requested['copy'] || $tag !== null;
$checkOnly = $requested['check'];
$checkReference = checkReference($repo, trim((string)$config['CHECK_REFERENCE']), $version);
$packageGit = null;

if ($checkOnly && $copy) {
	fail('--check только проверяет перевод и не сочетается с --copy и --tag. Проверка и так выполняется перед ними.' . PHP_EOL . buildUsage());
}

if ($copy) {
	$packageGit = packageGitRoot($packageDir);

	if ($tag !== null) {
		assertPackageClean($packageGit);
		assertTagFree($packageGit, $tag);
	}
}

$buildRoot = $scriptDir . DIRECTORY_SEPARATOR . 'build';
$extractDir = $buildRoot . DIRECTORY_SEPARATOR . 'src';
$stagingDir = $buildRoot . DIRECTORY_SEPARATOR . 'staging';
$distDir = $scriptDir . DIRECTORY_SEPARATOR . 'dist';
$zipPath = $distDir . DIRECTORY_SEPARATOR . 'ocn_language_russian.ocmod.zip';

assertInside($scriptDir, $buildRoot);
removeTree($buildRoot);

if (!mkdir($extractDir, 0777, true) && !is_dir($extractDir)) {
	fail('Не удалось создать ' . $extractDir);
}

if (!mkdir($stagingDir, 0777, true) && !is_dir($stagingDir)) {
	fail('Не удалось создать ' . $stagingDir);
}

$skeletonCount = copySkeleton($packageRoot, $stagingDir);
$archivePaths = [
	'upload/admin/language/ru-ru'                     => 'admin/language/ru-ru/',
	'upload/catalog/language/ru-ru'                   => 'catalog/language/ru-ru/',
	'upload/extension/opencart/admin/language/ru-ru'  => 'admin/language/ru-ru/extension/opencart/',
	'upload/extension/opencart/catalog/language/ru-ru' => 'catalog/language/ru-ru/extension/opencart/',
];

$tarPath = $buildRoot . DIRECTORY_SEPARATOR . 'source.tar';
$archiveArgs = array_merge(
	['archive', '--format=tar', '--output=' . $tarPath, $branch, '--'],
	array_keys($archivePaths)
);
runGit($repo, $archiveArgs);

if (!is_file($tarPath)) {
	fail('git archive не создал ' . $tarPath);
}

extractTar($tarPath, $extractDir);
unset($tarPath);
@unlink($buildRoot . DIRECTORY_SEPARATOR . 'source.tar');

$phraseStats = copyPhrases($extractDir, $stagingDir, $archivePaths);

$checkReport = runTranslationCheck($repo, $checkReference, $buildRoot, $stagingDir);

if ($checkOnly) {
	exit($checkReport['errors'] ? 1 : 0);
}

if ($checkReport['errors']) {
	if ($tag !== null) {
		fail('Проверка перевода нашла ошибки. Коммит и тег ' . $tag . ' не созданы, архивы не собраны.');
	}

	fwrite(STDERR, 'Проверка перевода нашла ошибки. Архивы собираются для теста, но с --tag релиз не пройдёт.' . PHP_EOL);
}

$install['version'] = $version;
$installJson = encodeInstall($install);
writeFile($stagingDir . DIRECTORY_SEPARATOR . 'install.json', $installJson);

if (!is_dir($distDir) && !mkdir($distDir, 0777, true) && !is_dir($distDir)) {
	fail('Не удалось создать ' . $distDir);
}

if (is_file($zipPath)) {
	unlink($zipPath);
}

writeZip($stagingDir, $zipPath);
verifyZip($zipPath, $repo, $branch, $packageRoot, $install);

$installZipPath = $distDir . DIRECTORY_SEPARATOR . 'ocn_language_russian.install.zip';
$worktree = branchWorktree($repo, $branch);
writeInstallZip($stagingDir, $buildRoot, $worktree, $installZipPath, $zipPath);

fwrite(STDOUT, 'Версия русификатора: ' . $version . PHP_EOL);
fwrite(STDOUT, 'Файлов каркаса: ' . $skeletonCount . PHP_EOL);
fwrite(STDOUT, 'Файлов фраз: ' . $phraseStats['copied'] . PHP_EOL);
fwrite(STDOUT, 'Пропущено: ' . $phraseStats['skipped'] . PHP_EOL);
fwrite(STDOUT, 'Архив для установленного магазина: ' . $zipPath . PHP_EOL);
fwrite(STDOUT, 'Архив для установки с нуля: ' . $installZipPath . PHP_EOL);

if ($packageGit !== null) {
	publishPackage($packageGit, $repo, $packageRoot, $stagingDir, $version, $tag, $zipPath);
}

function fail(string $message): void {
	fwrite(STDERR, $message . PHP_EOL);
	exit(1);
}

function parseEnvFile(string $path): array {
	$lines = file($path, FILE_IGNORE_NEW_LINES);

	if ($lines === false) {
		fail('Не удалось прочитать ' . $path);
	}

	$vars = [];

	foreach ($lines as $line) {
		$line = trim($line);

		if (str_starts_with($line, "\xEF\xBB\xBF")) {
			$line = substr($line, 3);
		}

		if ($line === '' || str_starts_with($line, '#')) {
			continue;
		}

		if (str_starts_with($line, 'export ')) {
			$line = trim(substr($line, 7));
		}

		$eq = strpos($line, '=');

		if ($eq === false) {
			continue;
		}

		$key = trim(substr($line, 0, $eq));
		$value = trim(substr($line, $eq + 1));

		if (
			(str_starts_with($value, '"') && str_ends_with($value, '"'))
			|| (str_starts_with($value, "'") && str_ends_with($value, "'"))
		) {
			$value = substr($value, 1, -1);
		}

		$vars[$key] = $value;
	}

	return $vars;
}

function toAbsolute(string $path): string {
	$path = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
	$isAbsolute = (bool)preg_match('#^[A-Za-z]:[\\\\/]#', $path) || str_starts_with($path, '\\\\');

	if (!$isAbsolute) {
		$cwd = getcwd();

		if ($cwd === false) {
			fail('Не удалось определить текущий каталог');
		}

		$path = $cwd . DIRECTORY_SEPARATOR . $path;
	}

	$real = realpath($path);

	if ($real === false) {
		fail('Каталог не найден: ' . $path);
	}

	return $real;
}

function packageRoot(string $packageDir): string {
	$candidates = [
		$packageDir . DIRECTORY_SEPARATOR . 'ocn_language_russian.ocmod',
		$packageDir,
	];

	foreach ($candidates as $dir) {
		if (is_file($dir . DIRECTORY_SEPARATOR . 'install.json')) {
			return $dir;
		}
	}

	fail('В пакете нет install.json: ' . $packageDir);
}

function readInstall(string $path): array {
	$raw = file_get_contents($path);

	if ($raw === false) {
		fail('Не удалось прочитать ' . $path);
	}

	$data = json_decode($raw, true);

	if (!is_array($data)) {
		fail('Не удалось разобрать ' . $path);
	}

	foreach (['name', 'code', 'author', 'link', 'description'] as $key) {
		if (!isset($data[$key]) || !is_string($data[$key]) || $data[$key] === '') {
			fail('В install.json пакета нет строки ' . $key);
		}
	}

	return $data;
}

function opencartVersion(string $repo, string $branch): string {
	$index = runGit($repo, ['show', $branch . ':upload/index.php']);

	if (!preg_match('/define\(\s*[\'"]VERSION[\'"]\s*,\s*[\'"]([^\'"]+)[\'"]\s*\)/', $index, $match)) {
		fail('В ' . $branch . ':upload/index.php не найдена константа VERSION');
	}

	return $match[1];
}

/**
 * Эталон для проверки: CHECK_REFERENCE из .env, иначе первые четыре числа версии
 * (4.1.0.4.RE9 → 4.1.0.4). Это тег или ветка в форке OpenCart.
 */
function checkReference(string $repo, string $configured, string $version): string {
	$reference = $configured;

	if ($reference === '') {
		if (!preg_match('/^\d+\.\d+\.\d+\.\d+/', $version, $match)) {
			fail('Из версии ' . $version . ' не выделить версию OpenCart для проверки перевода. Задайте CHECK_REFERENCE в .env.');
		}

		$reference = $match[0];
	}

	if (!preg_match('#^[A-Za-z0-9][A-Za-z0-9._/\-]*$#', $reference) || str_contains($reference, '..')) {
		fail('Некорректный CHECK_REFERENCE: ' . $reference);
	}

	$result = runCommand(['git', '-C', $repo, 'rev-parse', '--verify', '--quiet', $reference . '^{commit}'], $repo);

	if ($result['code'] !== 0) {
		fail('В форке нет тега или ветки ' . $reference . ' для проверки перевода. Получите теги OpenCart (git fetch upstream --tags) или задайте CHECK_REFERENCE в .env.');
	}

	return $reference;
}

/**
 * Достаёт en-gb и контроллеры эталона через git archive, сверяет с ними собранные
 * фразы и печатает отчёт.
 */
function runTranslationCheck(string $repo, string $reference, string $buildRoot, string $stagingDir): array {
	$referenceDir = $buildRoot . DIRECTORY_SEPARATOR . 'reference';
	$tarPath = $buildRoot . DIRECTORY_SEPARATOR . 'reference.tar';

	if (!mkdir($referenceDir, 0777, true) && !is_dir($referenceDir)) {
		fail('Не удалось создать ' . $referenceDir);
	}

	runGit($repo, [
		'archive', '--format=tar', '--output=' . $tarPath, $reference, '--',
		'upload/admin/language/en-gb',
		'upload/catalog/language/en-gb',
		'upload/extension/opencart/admin/language/en-gb',
		'upload/extension/opencart/catalog/language/en-gb',
		'upload/admin/controller',
		'upload/catalog/controller',
		'upload/extension/opencart/admin/controller',
		'upload/extension/opencart/catalog/controller',
	]);
	extractTar($tarPath, $referenceDir);
	@unlink($tarPath);

	$report = checkTranslation($referenceDir . DIRECTORY_SEPARATOR . 'upload', $stagingDir);
	fwrite(STDOUT, checkFormat($report, $reference));

	return $report;
}

function scriptArgs(): array {
	if (isset($_SERVER['argv']) && is_array($_SERVER['argv'])) {
		return $_SERVER['argv'];
	}

	return [];
}

function buildUsage(): string {
	return implode(PHP_EOL, [
		'Сборка русификатора. Запуск из корня форка или из каталога скрипта:',
		'  php ocn/language/build.php',
		'  php build.php 4.1.0.4.RE12',
		'  php build.php --version=4.1.0.4.RE12',
		'  php build.php 4.1.0.4.RE12 --copy',
		'  php ocn/language/build.php 4.1.0.4.RE12 --tag=4.1.0.4.RE12',
		'  php ocn/language/build.php 4.1.0.4.RE12 --tag 4.1.0.4.RE12',
		'Версия с планом миграции берётся из install.json. Ядро сверяется с веткой OPENCART_BRANCH.',
		'Без --copy и --tag в dist/ собираются два zip, дерево пакета не меняется.',
		'ocn_language_russian.ocmod.zip ставят в уже установленный магазин через установщик расширений.',
		'ocn_language_russian.install.zip распаковывают поверх дистрибутива OpenCart до запуска /install/ и в мастере выбирают русский.',
		'--copy кладёт ru-ru в ocn_language_russian.ocmod и обновляет version в install.json и composer.json, без коммита.',
		'--tag подразумевает --copy, затем коммит и аннотированный тег. Zip в git не добавляется, если его там ещё нет. Push не выполняется.',
		'  php build.php --check',
		'Перед сборкой фразы ветки сверяются с en-gb и контроллерами OpenCart той же версии (тег из CHECK_REFERENCE',
		'или первые четыре числа версии). --check только печатает отчёт и выходит с кодом 1, если есть ошибки.',
		'Без --check сборка с ошибками проверки собирает zip для теста, а --tag останавливается до коммита.',
	]);
}

function parseBuildArgs(array $argv): array {
	$args = array_slice($argv, 1);

	if (in_array('-h', $args, true) || in_array('--help', $args, true)) {
		fwrite(STDOUT, buildUsage() . PHP_EOL);
		exit(0);
	}

	$positional = null;
	$flagVersion = null;
	$flagVersionSeen = false;
	$tag = null;
	$tagSeen = false;
	$copy = false;
	$check = false;

	for ($index = 0, $count = count($args); $index < $count; $index++) {
		$arg = $args[$index];

		if ($arg === '--check') {
			if ($check) {
				fail('Флаг --check указан дважды.' . PHP_EOL . buildUsage());
			}

			$check = true;
			continue;
		}

		if ($arg === '--copy') {
			if ($copy) {
				fail('Флаг --copy указан дважды.' . PHP_EOL . buildUsage());
			}

			$copy = true;
			continue;
		}

		if ($arg === '--version' || $arg === '--tag') {
			$next = $args[$index + 1] ?? null;

			if ($next === null || str_starts_with($next, '-')) {
				fail('У ' . $arg . ' нет значения.' . PHP_EOL . buildUsage());
			}

			$index++;

			if ($arg === '--version') {
				if ($flagVersionSeen) {
					fail('Версия указана дважды.' . PHP_EOL . buildUsage());
				}

				$flagVersion = $next;
				$flagVersionSeen = true;
			} else {
				if ($tagSeen) {
					fail('Тег указан дважды.' . PHP_EOL . buildUsage());
				}

				$tag = $next;
				$tagSeen = true;
			}

			continue;
		}

		if (str_starts_with($arg, '--version=')) {
			if ($flagVersionSeen) {
				fail('Версия указана дважды.' . PHP_EOL . buildUsage());
			}

			$flagVersion = substr($arg, strlen('--version='));
			$flagVersionSeen = true;
			continue;
		}

		if (str_starts_with($arg, '--tag=')) {
			if ($tagSeen) {
				fail('Тег указан дважды.' . PHP_EOL . buildUsage());
			}

			$tag = substr($arg, strlen('--tag='));
			$tagSeen = true;
			continue;
		}

		if (str_starts_with($arg, '-')) {
			fail('Неизвестный аргумент: ' . $arg . PHP_EOL . buildUsage());
		}

		if ($positional !== null) {
			fail('Ожидается один позиционный аргумент — версия.' . PHP_EOL . buildUsage());
		}

		$positional = $arg;
	}

	$version = null;

	if ($positional !== null && $flagVersionSeen) {
		$fromPositional = requireToken($positional, 'Версия');
		$fromFlag = requireToken((string)$flagVersion, 'Версия');

		if ($fromPositional !== $fromFlag) {
			fail('Позиционный аргумент и --version задают разные версии.' . PHP_EOL . buildUsage());
		}

		$version = $fromPositional;
	} elseif ($flagVersionSeen) {
		$version = requireToken((string)$flagVersion, 'Версия');
	} elseif ($positional !== null) {
		$version = requireToken($positional, 'Версия');
	}

	return [
		'version' => $version,
		'tag'     => $tagSeen ? requireToken((string)$tag, 'Тег') : null,
		'copy'    => $copy,
		'check'   => $check,
	];
}

function requireToken(string $raw, string $label): string {
	if (str_contains($raw, "\n") || str_contains($raw, "\r")) {
		fail('Параметр «' . $label . '» не должен содержать перевод строки.' . PHP_EOL . buildUsage());
	}

	$value = trim($raw);

	if ($value === '') {
		fail('Параметр «' . $label . '» не может быть пустым.' . PHP_EOL . buildUsage());
	}

	return $value;
}

function packageGitRoot(string $packageDir): string {
	$git = $packageDir . DIRECTORY_SEPARATOR . '.git';

	if (!is_dir($git) && !is_file($git)) {
		fail('Каталог пакета не является git-репозиторием: ' . $packageDir);
	}

	return $packageDir;
}

function assertPackageClean(string $packageGit): void {
	$status = runPackageGit($packageGit,['status', '--porcelain']);

	if (trim($status) !== '') {
		fail("Репозиторий пакета содержит посторонние изменения. Сборка с --tag остановлена, файлы не перезаписаны:\n" . rtrim($status));
	}
}

function assertTagFree(string $packageGit, string $tag): void {
	$format = runCommand(['git', 'check-ref-format', 'refs/tags/' . $tag]);

	if ($format['code'] !== 0) {
		fail('Некорректное имя тега: ' . $tag . PHP_EOL . buildUsage());
	}

	$existing = runCommand(['git', '-C', $packageGit, 'rev-parse', '-q', '--verify', 'refs/tags/' . $tag]);

	if ($existing['code'] === 0) {
		fail('Тег уже есть в репозитории пакета: ' . $tag);
	}
}

function publishPackage(string $packageGit, string $forkRepo, string $packageRoot, string $stagingDir, string $version, ?string $tag, string $zipPath): void {
	$packageGit = str_replace('\\', '/', $packageGit);
	$forkRepo = str_replace('\\', '/', $forkRepo);

	if (strtolower($packageGit) === strtolower($forkRepo)) {
		fail('PACKAGE_DIR указывает на форк OpenCart, а не на репозиторий пакета. Коммит не создан.');
	}

	if ($tag !== null) {
		assertPackageClean($packageGit);
	}

	$top = realpath(trim(runPackageGit($packageGit,['rev-parse', '--show-toplevel'])));
	$top = $top === false ? '' : str_replace('\\', '/', $top);

	if ($top === '' || strtolower($top) !== strtolower($packageGit)) {
		fail('Каталог пакета не является корнем своего git-репозитория: ' . $packageGit);
	}

	mirrorTree($stagingDir, $packageRoot);
	updateComposerVersion($packageGit . '/composer.json', $version);

	$zips = trackedLanguageZips($packageGit);

	foreach ($zips as $relativeZip) {
		$destination = $packageGit . '/' . $relativeZip;
		$directory = dirname($destination);

		if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
			fail('Не удалось создать каталог ' . $directory);
		}

		if (!copy($zipPath, $destination)) {
			fail('Не удалось скопировать zip в пакет: ' . $relativeZip);
		}
	}

	if ($tag === null) {
		fwrite(STDOUT, 'Дерево пакета обновлено, коммит не создан.' . PHP_EOL);
		return;
	}

	$relativeRoot = relativeTo($packageGit, $packageRoot);
	$add = ['add', '-A', '--', $relativeRoot, 'composer.json'];

	foreach ($zips as $relativeZip) {
		$add[] = $relativeZip;
	}

	runPackageGit($packageGit,$add);

	$staged = runPackageGit($packageGit,['diff', '--cached', '--name-only', '-z']);

	foreach (explode("\0", $staged) as $path) {
		if ($path === '') {
			continue;
		}

		$normalized = str_replace('\\', '/', $path);

		if (basename($normalized) === '.env') {
			runPackageGit($packageGit,['reset', '-q']);
			fail('Отказ: в коммит пакета попал бы .env. Индекс сброшен, коммит не создан.');
		}
	}

	$status = runPackageGit($packageGit,['status', '--porcelain']);

	if (trim($status) === '') {
		fail('В репозитории пакета нет изменений для коммита. Тег не создан.');
	}

	runPackageGit($packageGit,['commit', '-m', $version]);
	runPackageGit($packageGit,['tag', '-a', $tag, '-m', $version]);

	fwrite(STDOUT, 'Коммит пакета: ' . $version . PHP_EOL);
	fwrite(STDOUT, 'Тег пакета: ' . $tag . PHP_EOL);

	verifyZipAgainstTag($packageGit, $tag, $relativeRoot, $zipPath, dirname($stagingDir));

	if ($zips !== []) {
		fwrite(STDOUT, 'Zip в пакете: ' . implode(', ', $zips) . PHP_EOL);
	}
}

function trackedLanguageZips(string $packageGit): array {
	$listed = runPackageGit($packageGit,['ls-files', '-z']);
	$paths = [];

	foreach (explode("\0", $listed) as $path) {
		$normalized = str_replace('\\', '/', $path);

		if ($normalized !== '' && str_ends_with($normalized, 'ocn_language_russian.ocmod.zip')) {
			$paths[] = $normalized;
		}
	}

	return $paths;
}

function updateComposerVersion(string $path, string $version): void {
	if (!is_file($path)) {
		return;
	}

	$raw = file_get_contents($path);

	if ($raw === false) {
		fail('Не удалось прочитать ' . $path);
	}

	$data = json_decode($raw, true);

	if (!is_array($data) || !array_key_exists('version', $data)) {
		return;
	}

	if (!is_string($data['version'])) {
		fail('Поле version в composer.json не является строкой: ' . $path);
	}

	$encoded = json_encode($version, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

	if ($encoded === false) {
		fail('Не удалось закодировать версию для composer.json');
	}

	$count = 0;
	$updated = preg_replace(
		'/"version"\s*:\s*"(?:[^"\\\\]|\\\\.)*"/',
		'"version": ' . $encoded,
		$raw,
		1,
		$count
	);

	if (!is_string($updated) || $count !== 1) {
		fail('Не удалось обновить version в ' . $path);
	}

	writeFile($path, $updated);
}

function mirrorTree(string $source, string $dest): void {
	$expected = [];
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)
	);

	foreach ($iterator as $item) {
		if (!$item->isFile()) {
			continue;
		}

		$relative = relativeTo($source, $item->getPathname());

		if ($relative === '.env' || str_ends_with($relative, '/.env')) {
			fail('Сборка содержит .env, в пакет он не копируется: ' . $relative);
		}

		copyInto($dest, $relative, $item->getPathname());
		$expected[$relative] = true;
	}

	$existing = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($dest, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	$remove = [];

	foreach ($existing as $item) {
		$relative = relativeTo($dest, $item->getPathname());

		if ($relative === '.git' || str_starts_with($relative, '.git/')) {
			continue;
		}

		if ($item->isFile() && !isset($expected[$relative])) {
			$remove[] = $item->getPathname();
		}
	}

	foreach ($remove as $path) {
		if (is_file($path) && !unlink($path)) {
			fail('Не удалось удалить устаревший файл пакета: ' . $path);
		}
	}

	$directories = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($dest, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST
	);

	foreach ($directories as $item) {
		if (!$item->isDir()) {
			continue;
		}

		$entries = scandir($item->getPathname());

		if ($entries !== false && count($entries) === 2) {
			rmdir($item->getPathname());
		}
	}
}

/**
 * Git of the OpenCart fork. core.autocrlf=false keeps git archive and git show
 * from converting LF to CRLF in the phrases that go into the zip.
 */
function runGit(string $repo, array $args): string {
	return gitOutput(['git', '-C', $repo, '-c', 'core.autocrlf=false'], $repo, $args);
}

/**
 * Git of the package repository, with the user's own core.autocrlf. Its
 * working tree was checked out with that setting, so status, add and commit
 * must see it the same way. With core.autocrlf=false forced, a file checked
 * out as CRLF over an LF blob was committed as CRLF: a whole-file diff that
 * changed only line endings.
 */
function runPackageGit(string $repo, array $args): string {
	return gitOutput(['git', '-C', $repo], $repo, $args);
}

function gitOutput(array $git, string $repo, array $args): string {
	$result = runCommand(array_merge($git, $args), $repo);

	if ($result['code'] !== 0) {
		fail('git завершился с кодом ' . $result['code'] . ': git ' . implode(' ', $args) . "\n" . trim($result['stderr']));
	}

	return $result['stdout'];
}

function runCommand(array $command, ?string $cwd = null): array {
	// stderr goes to a file, not a pipe: reading stdout to the end while the
	// child fills the stderr pipe (git add prints a CRLF warning per file)
	// blocks both processes. stream_select() does not work on Windows pipes.
	$stderrFile = tempnam(sys_get_temp_dir(), 'ocn');

	if ($stderrFile === false) {
		fail('Не удалось создать временный файл для stderr.');
	}

	$descriptors = [
		0 => ['pipe', 'r'],
		1 => ['pipe', 'w'],
		2 => ['file', $stderrFile, 'w'],
	];
	$process = proc_open($command, $descriptors, $pipes, $cwd);

	if (!is_resource($process)) {
		@unlink($stderrFile);
		fail('Не удалось запустить: ' . implode(' ', $command));
	}

	fclose($pipes[0]);
	$stdout = stream_get_contents($pipes[1]);
	fclose($pipes[1]);

	$code = proc_close($process);
	$stderr = file_get_contents($stderrFile);
	@unlink($stderrFile);

	return [
		'code'   => $code,
		'stdout' => $stdout === false ? '' : $stdout,
		'stderr' => $stderr === false ? '' : $stderr,
	];
}

function assertInside(string $parent, string $child): void {
	$parent = strtolower(str_replace('\\', '/', rtrim($parent, '/\\')));
	$child = strtolower(str_replace('\\', '/', $child));

	if (!str_starts_with($child, $parent . '/')) {
		fail('Отказ: путь вне каталога скрипта: ' . $child);
	}
}

function removeTree(string $dir): void {
	if (!file_exists($dir)) {
		return;
	}

	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST
	);

	foreach ($iterator as $item) {
		if ($item->isDir()) {
			rmdir($item->getPathname());
		} else {
			unlink($item->getPathname());
		}
	}

	rmdir($dir);
}

/**
 * Copies the extension skeleton into staging. With core.autocrlf=true the working tree
 * holds CRLF while Git stores LF: a file stored as LF goes into the zip as LF, so the
 * archive matches the tag byte for byte. Files stored with CRLF stay as they are.
 */
function copySkeleton(string $packageRoot, string $stagingDir): int {
	$count = 0;
	$lfInIndex = skeletonLfFiles($packageRoot);
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($packageRoot, FilesystemIterator::SKIP_DOTS)
	);

	foreach ($iterator as $item) {
		if (!$item->isFile()) {
			continue;
		}

		$relative = relativeTo($packageRoot, $item->getPathname());

		if (shouldSkipSkeleton($relative)) {
			continue;
		}

		copyInto($stagingDir, $relative, $item->getPathname());

		if (isset($lfInIndex[$relative])) {
			$copied = $stagingDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
			$contents = file_get_contents($copied);

			if ($contents !== false && str_contains($contents, "\r\n")) {
				writeFile($copied, str_replace("\r\n", "\n", $contents));
			}
		}

		$count++;
	}

	if ($count === 0) {
		fail('Каркас расширения пуст: ' . $packageRoot);
	}

	return $count;
}

/**
 * @return array<string, true> paths relative to $packageRoot that Git stores with LF
 *                             (empty when the skeleton is not in a Git work tree)
 */
function skeletonLfFiles(string $packageRoot): array {
	$result = runCommand(['git', '-C', $packageRoot, 'ls-files', '--eol', '-z', '--', '.'], $packageRoot);

	if ($result['code'] !== 0) {
		return [];
	}

	$files = [];

	foreach (explode("\0", $result['stdout']) as $line) {
		if (preg_match('#^i/lf\s.*?\t(.+)$#s', $line, $match)) {
			$files[str_replace('\\', '/', $match[1])] = true;
		}
	}

	return $files;
}

/**
 * After --tag: every file of the extension in the tag must be in ocmod.zip with the same
 * bytes, and the zip must hold nothing else. Writes SHA-256 of both archives to SHA256SUMS.
 */
function verifyZipAgainstTag(string $packageGit, string $tag, string $relativeRoot, string $zipPath, string $buildRoot): void {
	$tarPath = $buildRoot . DIRECTORY_SEPARATOR . 'tag.tar';
	$tagDir = $buildRoot . DIRECTORY_SEPARATOR . 'tag';
	removeTree($tagDir);

	if (!mkdir($tagDir, 0777, true) && !is_dir($tagDir)) {
		fail('Не удалось создать ' . $tagDir);
	}

	gitOutput(['git', '-C', $packageGit, '-c', 'core.autocrlf=false'], $packageGit, ['archive', '--format=tar', '--output=' . $tarPath, $tag, '--', $relativeRoot]);
	extractTar($tarPath, $tagDir);
	@unlink($tarPath);

	$root = $tagDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeRoot);
	$inTag = [];
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

	foreach ($iterator as $item) {
		if ($item->isFile()) {
			$inTag[relativeTo($root, $item->getPathname())] = $item->getPathname();
		}
	}

	$inZip = [];

	foreach (zipEntries($zipPath) as $name) {
		if (!str_ends_with($name, '/')) {
			$inZip[$name] = true;
		}
	}

	$problems = [];

	foreach ($inTag as $relative => $file) {
		if (!isset($inZip[$relative])) {
			$problems[] = 'нет в архиве: ' . $relative;
		} elseif (zipRead($zipPath, $relative) !== file_get_contents($file)) {
			$problems[] = 'отличается от тега: ' . $relative;
		}
	}

	foreach (array_keys($inZip) as $relative) {
		if (!isset($inTag[$relative])) {
			$problems[] = 'нет в теге: ' . $relative;
		}
	}

	removeTree($tagDir);

	if ($problems) {
		fail('Архив не совпадает с тегом ' . $tag . ":\n" . implode("\n", array_slice($problems, 0, 30)) . "\nТег создан локально: проверьте и при необходимости удалите его (git tag -d " . $tag . ').');
	}

	$sums = '';

	foreach ([$zipPath, dirname($zipPath) . DIRECTORY_SEPARATOR . 'ocn_language_russian.install.zip'] as $archive) {
		$sums .= hash_file('sha256', $archive) . '  ' . basename($archive) . "\n";
	}

	writeFile(dirname($zipPath) . DIRECTORY_SEPARATOR . 'SHA256SUMS', $sums);
	fwrite(STDOUT, 'Архив совпадает с тегом ' . $tag . ': файлов ' . count($inTag) . '.' . PHP_EOL . $sums);
}

function shouldSkipSkeleton(string $relative): bool {
	$relative = str_replace('\\', '/', $relative);

	foreach (explode('/', $relative) as $part) {
		if ($part === '.git' || $part === '.idea' || $part === 'vendor') {
			return true;
		}
	}

	if ($relative === 'install.json') {
		return true;
	}

	if ($relative === 'admin/language/ru-ru/language/russian.php' || $relative === 'admin/language/ru-ru/kit/risk.php') {
		return false;
	}

	if (str_starts_with($relative, 'admin/language/ru-ru/') || str_starts_with($relative, 'catalog/language/ru-ru/')) {
		return true;
	}

	return false;
}

function copyPhrases(string $extractDir, string $stagingDir, array $archivePaths): array {
	$prefixes = [];

	foreach ($archivePaths as $from => $to) {
		$prefixes[rtrim(str_replace('\\', '/', $from), '/') . '/'] = rtrim(str_replace('\\', '/', $to), '/') . '/';
	}

	uksort($prefixes, static function (string $a, string $b): int {
		return strlen($b) <=> strlen($a);
	});

	$copied = 0;
	$skipped = 0;
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($extractDir, FilesystemIterator::SKIP_DOTS)
	);

	foreach ($iterator as $item) {
		if (!$item->isFile()) {
			continue;
		}

		$relative = relativeTo($extractDir, $item->getPathname());
		$destination = null;

		foreach ($prefixes as $from => $to) {
			if (str_starts_with($relative, $from)) {
				$destination = $to . substr($relative, strlen($from));
				break;
			}
		}

		if ($destination === null) {
			continue;
		}

		if (preg_match('#(^|/)language/ru/#', $destination)) {
			fail('В переводе осталась папка ru/: ' . $destination);
		}

		if (shouldSkipTranslation($relative, $item->getPathname())) {
			$skipped++;
			continue;
		}

		if ($destination === 'admin/language/ru-ru/language/russian.php' || $destination === 'admin/language/ru-ru/kit/risk.php') {
			$skipped++;
			continue;
		}

		copyInto($stagingDir, $destination, $item->getPathname());
		$copied++;
	}

	if ($copied === 0) {
		fail('Из git archive не скопировано ни одного файла перевода. Проверьте ветку и пути upload/**/language/ru-ru.');
	}

	foreach ($prefixes as $destinationPrefix) {
		$found = false;
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($stagingDir, FilesystemIterator::SKIP_DOTS)
		);

		foreach ($iterator as $item) {
			if (!$item->isFile()) {
				continue;
			}

			$relative = relativeTo($stagingDir, $item->getPathname());

			if (str_starts_with($relative, $destinationPrefix)) {
				$found = true;
				break;
			}
		}

		if (!$found) {
			fail('После перекладки нет файлов в ' . $destinationPrefix);
		}
	}

	return ['copied' => $copied, 'skipped' => $skipped];
}

function shouldSkipTranslation(string $relative, string $absolute): bool {
	$relative = str_replace('\\', '/', $relative);
	$name = basename($relative);

	if (preg_match('#(^|/)install(/|$)#', $relative)) {
		return true;
	}

	if (preg_match('#(^|/)en-gb(/|$)#', $relative)) {
		return true;
	}

	if (preg_match('/^oc_.+_example(\..*)?$/i', $name)) {
		return true;
	}

	if (str_ends_with(strtolower($name), '.php')) {
		$content = file_get_contents($absolute);

		if ($content === false || !str_contains($content, '$_[')) {
			return true;
		}
	}

	return false;
}

function copyInto(string $stagingDir, string $relative, string $source): void {
	$relative = str_replace('\\', '/', $relative);

	if (str_contains($relative, '..') || str_starts_with($relative, '/')) {
		fail('Некорректный путь назначения: ' . $relative);
	}

	$destination = $stagingDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
	$directory = dirname($destination);

	if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
		fail('Не удалось создать каталог ' . $directory);
	}

	if (!copy($source, $destination)) {
		fail('Не удалось скопировать ' . $source);
	}
}

function relativeTo(string $root, string $path): string {
	$root = rtrim(str_replace('\\', '/', $root), '/') . '/';
	$path = str_replace('\\', '/', $path);

	if (!str_starts_with($path, $root)) {
		fail('Путь вне корня: ' . $path);
	}

	return substr($path, strlen($root));
}

function encodeInstall(array $data): string {
	$json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

	if ($json === false) {
		fail('Не удалось закодировать install.json');
	}

	$json = preg_replace_callback('/^(?:    )+/m', static function (array $match): string {
		return str_repeat('  ', intdiv(strlen($match[0]), 4));
	}, $json);

	return $json . "\n";
}

function writeFile(string $path, string $contents): void {
	if (file_put_contents($path, $contents) === false) {
		fail('Не удалось записать ' . $path);
	}
}

function extractTar(string $tar, string $dest): void {
	try {
		$phar = new PharData($tar);
		$phar->extractTo($dest, null, true);
		unset($phar);

		return;
	} catch (Throwable $exception) {
		$pharError = $exception->getMessage();
	}

	$result = runCommand(['tar', '-xf', $tar, '-C', $dest]);

	if ($result['code'] !== 0) {
		fail("Не удалось распаковать git archive.\nPhar: " . $pharError . "\ntar: " . trim($result['stderr']));
	}
}

function writeZip(string $stagingDir, string $zipPath): void {
	if (class_exists(ZipArchive::class)) {
		$zip = new ZipArchive();
		$opened = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

		if ($opened !== true) {
			fail('Не удалось создать zip, код ' . $opened);
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($stagingDir, FilesystemIterator::SKIP_DOTS)
		);

		foreach ($iterator as $item) {
			if (!$item->isFile()) {
				continue;
			}

			$relative = relativeTo($stagingDir, $item->getPathname());

			if (!$zip->addFile($item->getPathname(), $relative)) {
				fail('Не удалось добавить в zip ' . $relative);
			}
		}

		if (!$zip->close()) {
			fail('Не удалось закрыть zip');
		}

		return;
	}

	$builder = new ZipBuilder();
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($stagingDir, FilesystemIterator::SKIP_DOTS)
	);

	foreach ($iterator as $item) {
		if (!$item->isFile()) {
			continue;
		}

		$relative = relativeTo($stagingDir, $item->getPathname());
		$contents = file_get_contents($item->getPathname());

		if ($contents === false) {
			fail('Не удалось прочитать ' . $item->getPathname());
		}

		$builder->addFile($relative, $contents);
	}

	$builder->save($zipPath);
}

function branchWorktree(string $repo, string $branch): string {
	$output = runGit($repo, ['worktree', 'list', '--porcelain']);
	$current = '';
	$found = '';

	foreach (preg_split("/\r\n|\n|\r/", $output) as $line) {
		if (str_starts_with($line, 'worktree ')) {
			$current = substr($line, strlen('worktree '));
		}

		if ($line === 'branch refs/heads/' . $branch) {
			$found = $current;
		}
	}

	if ($found === '') {
		fail('Ветка ' . $branch . ' не открыта в рабочем дереве. opencart-ru-ru.sql оттуда не прочитан, ветка не переключалась.');
	}

	$real = realpath($found);

	if ($real === false) {
		fail('Рабочее дерево ветки не найдено: ' . $found);
	}

	return $real;
}

function writeInstallZip(string $ocmodStaging, string $buildRoot, string $worktree, string $zipPath, string $ocmodZipPath): void {
	$staging = $buildRoot . DIRECTORY_SEPARATOR . 'staging-install';
	assertInside(dirname($buildRoot), $staging);

	if (is_dir($staging)) {
		removeTree($staging);
	}

	if (!mkdir($staging, 0777, true) && !is_dir($staging)) {
		fail('Не удалось создать ' . $staging);
	}

	copyTreeInto($ocmodStaging, $staging, 'upload/extension/ocn_language_russian');

	$languageDir = $worktree . DIRECTORY_SEPARATOR . 'upload' . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'language' . DIRECTORY_SEPARATOR . 'ru-ru';
	$sqlPath = $worktree . DIRECTORY_SEPARATOR . 'upload' . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'opencart-ru-ru.sql';

	if (!is_dir($languageDir)) {
		fail('В рабочем дереве нет языка мастера: ' . $languageDir);
	}

	if (!is_file($sqlPath)) {
		fail('В рабочем дереве нет ' . $sqlPath);
	}

	copyTreeInto($languageDir, $staging, 'upload/install/language/ru-ru');
	copyInto($staging, 'upload/install/opencart-ru-ru.sql', $sqlPath);

	if (is_file($zipPath)) {
		unlink($zipPath);
	}

	writeZip($staging, $zipPath);
	verifyInstallZip($zipPath, $sqlPath, $ocmodZipPath);
}

function copyTreeInto(string $source, string $destRoot, string $destPrefix): void {
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)
	);
	$copied = 0;

	foreach ($iterator as $item) {
		if (!$item->isFile()) {
			continue;
		}

		$relative = str_replace('\\', '/', $destPrefix) . '/' . relativeTo($source, $item->getPathname());
		copyInto($destRoot, $relative, $item->getPathname());
		$copied++;
	}

	if ($copied === 0) {
		fail('Нечего копировать из ' . $source);
	}
}

function verifyInstallZip(string $zipPath, string $sqlPath, string $ocmodZipPath): void {
	if (zipRead($zipPath, 'upload/extension/ocn_language_russian/install.json') !== zipRead($ocmodZipPath, 'install.json')) {
		fail('Манифесты в архивах установки и расширения отличаются.');
	}
	$required = [
		'upload/install/opencart-ru-ru.sql',
		'upload/install/language/ru-ru/default.php',
		'upload/install/language/ru-ru/install/step_1.php',
		'upload/extension/ocn_language_russian/install.json',
		'upload/extension/ocn_language_russian/admin/language/ru-ru/catalog/product.php',
		'upload/extension/ocn_language_russian/catalog/language/ru-ru/default.php',
		'upload/extension/ocn_language_russian/catalog/language/ru-ru/ru-ru.png',
	];
	$entries = zipEntries($zipPath);

	foreach ($required as $name) {
		if (!in_array($name, $entries, true)) {
			fail('В архиве установки с нуля нет ' . $name);
		}
	}

	foreach ($entries as $name) {
		if (!str_starts_with($name, 'upload/')) {
			fail('В архиве установки с нуля путь должен начинаться с upload/: ' . $name);
		}
	}

	$sql = zipRead($zipPath, 'upload/install/opencart-ru-ru.sql');
	$fromTree = file_get_contents($sqlPath);

	if ($fromTree === false || $sql !== $fromTree) {
		fail('opencart-ru-ru.sql в архиве не совпадает с рабочим деревом ветки');
	}

	foreach ([
		"'Русский'",
		"'ru-ru'",
		"'ru-ru,ru'",
		"'ocn_language_russian'",
		"'Российская Федерация'",
		"'config_language_catalog', 'ru-ru'",
		"'config_language_admin', 'ru-ru'",
		"('ocn_language_russian', 'language', 'russian')",
	] as $needle) {
		if (!str_contains($sql, $needle)) {
			fail('В opencart-ru-ru.sql архива нет ' . $needle);
		}
	}

	$step = zipRead($zipPath, 'upload/install/language/ru-ru/install/step_1.php');

	if (!preg_match('/\p{Cyrillic}/u', $step)) {
		fail('Язык мастера в архиве не на русском');
	}

	$productFromOcmod = zipRead($ocmodZipPath, 'admin/language/ru-ru/catalog/product.php');
	$productFromInstall = zipRead($zipPath, 'upload/extension/ocn_language_russian/admin/language/ru-ru/catalog/product.php');

	if ($productFromInstall !== $productFromOcmod) {
		fail('Фразы товара в архиве установки с нуля не совпадают с ocmod-архивом');
	}
}

function verifyZip(string $zipPath, string $repo, string $branch, string $packageRoot, array $manifest): void {
	$required = [
		'install.json',
		'admin/controller/language/russian.php',
		'admin/model/language/russian.php',
		'admin/view/template/language/russian.twig',
		'admin/language/en-gb/language/russian.php',
		'admin/language/ru-ru/language/russian.php',
		'admin/language/ru-ru/kit/risk.php',
		'admin/language/en-gb/kit/risk.php',
		'admin/language/ru-ru/catalog/product.php',
	];
	$entries = zipEntries($zipPath);

	foreach ($required as $name) {
		if (!in_array($name, $entries, true)) {
			fail('В zip нет ' . $name);
		}
	}

	foreach ($entries as $name) {
		if (str_starts_with($name, 'upload/') || $name === 'upload') {
			fail('В корне zip не должно быть upload/: ' . $name);
		}

		if (basename($name) === 'opencart-ru-ru.sql') {
			fail('В архиве для установленного магазина не должно быть opencart-ru-ru.sql');
		}

		if (preg_match('#(^|/)language/ru/#', $name)) {
			fail('В zip есть папка ru/: ' . $name);
		}
	}

	$install = zipRead($zipPath, 'install.json');
	$decoded = json_decode($install, true);

	if ($decoded !== $manifest) {
		fail('Манифест в архиве отличается от проверенного install.json.');
	}

	$productFromGit = runGit($repo, ['show', $branch . ':upload/admin/language/ru-ru/catalog/product.php']);
	$productFromZip = zipRead($zipPath, 'admin/language/ru-ru/catalog/product.php');

	if ($productFromZip !== $productFromGit) {
		fail('admin/language/ru-ru/catalog/product.php в архиве не совпадает с веткой ' . $branch);
	}

	$registration = file_get_contents($packageRoot . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'language' . DIRECTORY_SEPARATOR . 'ru-ru' . DIRECTORY_SEPARATOR . 'language' . DIRECTORY_SEPARATOR . 'russian.php');
	$registrationFromZip = zipRead($zipPath, 'admin/language/ru-ru/language/russian.php');

	if ($registration === false || $registrationFromZip !== $registration) {
		fail('Файл регистрации языка в архиве не совпадает с каркасом пакета');
	}
}

function zipEntries(string $path): array {
	return array_keys(zipCatalog($path));
}

function zipRead(string $path, string $name): string {
	$catalog = zipCatalog($path);

	if (!isset($catalog[$name])) {
		fail('В zip нет ' . $name);
	}

	$entry = $catalog[$name];
	$handle = fopen($path, 'rb');

	if ($handle === false) {
		fail('Не удалось открыть ' . $path);
	}

	fseek($handle, $entry['offset']);
	$header = fread($handle, 30);

	if ($header === false || strlen($header) !== 30) {
		fclose($handle);
		fail('Повреждён локальный заголовок zip: ' . $name);
	}

	$local = unpack('Vsig/vver/vflag/vmethod/vtime/vdate/Vcrc/Vcomp/Vuncomp/vnameLen/vextraLen', $header);

	if ($local['sig'] !== 0x04034b50) {
		fclose($handle);
		fail('Неверная сигнатура локального заголовка: ' . $name);
	}

	fseek($handle, $entry['offset'] + 30 + $local['nameLen'] + $local['extraLen']);
	$payload = fread($handle, $entry['compSize']);
	fclose($handle);

	if ($payload === false || strlen($payload) !== $entry['compSize']) {
		fail('Не удалось прочитать данные zip: ' . $name);
	}

	if ($entry['method'] === 0) {
		$data = $payload;
	} elseif ($entry['method'] === 8) {
		$data = gzinflate($payload);

		if ($data === false) {
			fail('Не удалось распаковать ' . $name);
		}
	} else {
		fail('Неподдерживаемый метод сжатия ' . $entry['method'] . ' у ' . $name);
	}

	if (strlen($data) !== $entry['size']) {
		fail('Размер ' . $name . ' в zip не сходится');
	}

	return $data;
}

function zipCatalog(string $path): array {
	$handle = fopen($path, 'rb');

	if ($handle === false) {
		fail('Не удалось открыть ' . $path);
	}

	$size = filesize($path);

	if ($size === false || $size < 22) {
		fclose($handle);
		fail('Слишком маленький zip: ' . $path);
	}

	$scan = min($size, 22 + 65535);
	fseek($handle, -$scan, SEEK_END);
	$tail = fread($handle, $scan);

	if ($tail === false) {
		fclose($handle);
		fail('Не удалось прочитать конец zip');
	}

	$position = strrpos($tail, "PK\x05\x06");

	if ($position === false) {
		fclose($handle);
		fail('В zip нет EOCD');
	}

	$eocd = unpack('Vsig/vdisk/vcdDisk/vdiskEntries/vtotal/VcdSize/VcdOffset/vcomment', substr($tail, $position, 22));
	fseek($handle, $eocd['cdOffset']);
	$central = fread($handle, $eocd['cdSize']);
	fclose($handle);

	if ($central === false || strlen($central) !== $eocd['cdSize']) {
		fail('Не удалось прочитать central directory');
	}

	$entries = [];
	$offset = 0;

	for ($index = 0; $index < $eocd['total']; $index++) {
		$header = unpack(
			'Vsig/vver/vneed/vflag/vmethod/vtime/vdate/Vcrc/Vcomp/Vuncomp/vnameLen/vextraLen/vcommentLen/vdisk/vinternal/Vexternal/Vlocal',
			substr($central, $offset, 46)
		);

		if ($header === false || $header['sig'] !== 0x02014b50) {
			fail('Повреждён central directory');
		}

		$name = substr($central, $offset + 46, $header['nameLen']);
		$entries[$name] = [
			'method'   => $header['method'],
			'compSize' => $header['comp'],
			'size'     => $header['uncomp'],
			'offset'   => $header['local'],
		];
		$offset += 46 + $header['nameLen'] + $header['extraLen'] + $header['commentLen'];
	}

	return $entries;
}

final class ZipBuilder {
	/** @var list<array{name:string,method:int,crc:int,size:int,compSize:int,data:string,offset:int}> */
	private array $files = [];

	public function addFile(string $name, string $contents): void {
		$name = str_replace('\\', '/', $name);

		if (str_contains($name, '..') || str_starts_with($name, '/')) {
			fail('Некорректное имя в zip: ' . $name);
		}

		$size = strlen($contents);
		$deflated = gzdeflate($contents, 9);

		if ($deflated === false || strlen($deflated) >= $size) {
			$method = 0;
			$stored = $contents;
		} else {
			$method = 8;
			$stored = $deflated;
		}

		$this->files[] = [
			'name'     => $name,
			'method'   => $method,
			'crc'      => crc32($contents),
			'size'     => $size,
			'compSize' => strlen($stored),
			'data'     => $stored,
			'offset'   => 0,
		];
	}

	public function save(string $path): void {
		$directory = dirname($path);

		if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
			fail('Не удалось создать ' . $directory);
		}

		$now = getdate();
		$dosTime = ($now['hours'] << 11) | ($now['minutes'] << 5) | intdiv($now['seconds'], 2);
		$dosDate = (($now['year'] - 1980) << 9) | ($now['mon'] << 5) | $now['mday'];
		$local = '';
		$central = '';
		$offset = 0;

		foreach ($this->files as $index => $file) {
			$nameLen = strlen($file['name']);
			$header = pack(
				'VvvvvvVVVvv',
				0x04034b50,
				20,
				0,
				$file['method'],
				$dosTime,
				$dosDate,
				$file['crc'],
				$file['compSize'],
				$file['size'],
				$nameLen,
				0
			);
			$this->files[$index]['offset'] = $offset;
			$local .= $header . $file['name'] . $file['data'];
			$offset += strlen($header) + $nameLen + $file['compSize'];
			$central .= pack(
				'VvvvvvvVVVvvvvvVV',
				0x02014b50,
				20,
				20,
				0,
				$file['method'],
				$dosTime,
				$dosDate,
				$file['crc'],
				$file['compSize'],
				$file['size'],
				$nameLen,
				0,
				0,
				0,
				0,
				0100644 << 16,
				$this->files[$index]['offset']
			);
			$central .= $file['name'];
		}

		if ($offset !== strlen($local)) {
			fail('Внутренняя ошибка сборки zip: смещение не сходится');
		}

		$eocd = pack(
			'VvvvvVVv',
			0x06054b50,
			0,
			0,
			count($this->files),
			count($this->files),
			strlen($central),
			$offset,
			0
		);

		if (file_put_contents($path, $local . $central . $eocd) === false) {
			fail('Не удалось записать ' . $path);
		}
	}
}
