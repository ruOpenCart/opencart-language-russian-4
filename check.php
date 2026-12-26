<?php
/**
 * Проверка перевода перед сборкой.
 *
 * Сверяет собранные фразы ru-ru (каталог staging, как они лягут в архив) с эталоном
 * OpenCart той же версии: файлами en-gb и контроллерами. Эталон и решение, что делать
 * с ошибками, задаёт build.php; здесь только сама проверка.
 *
 * Ошибки:
 *   file         — у файла en-gb с фразами нет пары в ru-ru;
 *   syntax       — файл ru-ru не разбирается PHP;
 *   key          — в ru-ru нет ключа из en-gb;
 *   english      — фраза осталась на английском;
 *   placeholder  — набор %s, %d и других подстановок не совпадает с en-gb;
 *   html         — в фразе не закрыт или лишний парный тег (например, </p>p>);
 *   usage        — контроллер читает ключ, которого нет ни в одном загруженном им файле.
 * Предупреждения:
 *   tags         — набор HTML-тегов отличается от en-gb, хотя теги сбалансированы;
 *   usage        — ключ из USAGE_WARN: в рантайме он обычно приходит из файла,
 *                  загруженного раньше в том же запросе.
 */

/**
 * Фразы, которые по смыслу остаются латиницей. Аббревиатуры из заглавных букв
 * (API, SKU, GDPR…) пропускаются отдельно, их сюда добавлять не нужно.
 */
const CHECK_LATIN_ALLOWED = [
	'PayPal',
	'OpenCart',
	'OpenCart Marketplace API',
	'Marketplace API',
	'Fixer',
];

/**
 * Ключи, которые контроллер не загружает сам: они попадают в язык из другого
 * файла в том же запросе. Не останавливают сборку, но печатаются.
 */
const CHECK_USAGE_WARN = [
	'admin/controller/event/language.php'      => ['backup'],
	'catalog/controller/event/language.php'    => ['backup'],
	'catalog/controller/mail/order.php'        => ['text_subscription_trial', 'text_subscription_duration', 'text_subscription_cancel'],
	'catalog/controller/mail/subscription.php' => ['text_subscription_trial'],
];

/**
 * Известные отличия набора HTML-тегов от en-gb: подпись переводчика в подвалах и текст
 * после оформления заказа. Для них не печатается предупреждение «другие теги»; баланс
 * пар тегов проверяется как у всех фраз.
 */
const CHECK_TAGS_KNOWN = [
	'admin/language/ru-ru/common/footer.php'      => ['text_footer'],
	'catalog/language/ru-ru/common/footer.php'    => ['text_powered'],
	'catalog/language/ru-ru/checkout/success.php' => ['text_customer', 'text_guest'],
];

/** Собственные словари расширения: английский файл — эталон для русского. */
const CHECK_OWN_DICTIONARIES = [
	'admin/language/%s/language/russian.php',
	'admin/language/%s/kit/risk.php',
];

/** Теги без закрывающей пары: их баланс не проверяется. */
const CHECK_VOID_TAGS = ['br', 'hr', 'img', 'input', 'meta', 'link', 'wbr', 'source', 'col', 'area', 'base', 'embed', 'param', 'track'];

/**
 * @param string $reference каталог upload/ эталонной версии OpenCart (en-gb и контроллеры)
 * @param string $staging   каталог со собранными фразами: admin/language/ru-ru, catalog/language/ru-ru
 *
 * @return array{errors: list<array>, warnings: list<array>, files: int, keys: int}
 */
function checkTranslation(string $reference, string $staging): array {
	$report = ['errors' => [], 'warnings' => [], 'files' => 0, 'keys' => 0];
	$reference = rtrim(str_replace('\\', '/', $reference), '/');
	$staging = rtrim(str_replace('\\', '/', $staging), '/');

	$pairs = [
		[$reference . '/admin/language/en-gb', $staging . '/admin/language/ru-ru', 'admin/language/ru-ru/'],
		[$reference . '/catalog/language/en-gb', $staging . '/catalog/language/ru-ru', 'catalog/language/ru-ru/'],
		[$reference . '/extension/opencart/admin/language/en-gb', $staging . '/admin/language/ru-ru/extension/opencart', 'admin/language/ru-ru/extension/opencart/'],
		[$reference . '/extension/opencart/catalog/language/en-gb', $staging . '/catalog/language/ru-ru/extension/opencart', 'catalog/language/ru-ru/extension/opencart/'],
	];

	foreach ($pairs as [$enDir, $ruDir, $label]) {
		if (!is_dir($enDir)) {
			checkAdd($report, 'errors', 'file', $label, '', 'в эталоне нет каталога ' . $enDir);
			continue;
		}

		foreach (checkPhpFiles($enDir) as $relative) {
			$en = checkLoad($enDir . '/' . $relative);

			if (!is_array($en) || !$en) {
				continue;
			}

			$path = $label . $relative;
			$report['files']++;

			if (!is_file($ruDir . '/' . $relative)) {
				checkAdd($report, 'errors', 'file', $path, '', 'нет файла, в en-gb ключей: ' . count($en));
				continue;
			}

			$ru = checkLoad($ruDir . '/' . $relative);

			if (is_string($ru)) {
				checkAdd($report, 'errors', 'syntax', $path, '', $ru);
				continue;
			}

			foreach ($en as $key => $enValue) {
				$report['keys']++;

				if (!array_key_exists($key, $ru)) {
					checkAdd($report, 'errors', 'key', $path, (string)$key, 'en-gb: ' . checkQuote($enValue));
					continue;
				}

				if (is_string($enValue) && is_string($ru[$key])) {
					checkPhrase($report, $path, (string)$key, $enValue, $ru[$key]);
				}
			}
		}
	}

	checkUsage($report, $reference, $staging);
	checkOwnDictionaries($report, $staging);

	return $report;
}

/**
 * Словари самого расширения (вкладки настроек, предупреждения Kit): русский против
 * английского по ключам в обе стороны, подстановкам и разметке.
 */
function checkOwnDictionaries(array &$report, string $staging): void {
	foreach (CHECK_OWN_DICTIONARIES as $pattern) {
		$enPath = sprintf($pattern, 'en-gb');
		$ruPath = sprintf($pattern, 'ru-ru');
		$enFile = $staging . '/' . $enPath;
		$ruFile = $staging . '/' . $ruPath;

		if (!is_file($enFile) || !is_file($ruFile)) {
			checkAdd($report, 'errors', 'file', is_file($enFile) ? $ruPath : $enPath, '', 'нет пары для словаря расширения');
			continue;
		}

		$en = checkLoad($enFile);
		$ru = checkLoad($ruFile);

		foreach ([[$enPath, $en], [$ruPath, $ru]] as [$path, $data]) {
			if (is_string($data)) {
				checkAdd($report, 'errors', 'syntax', $path, '', $data);
				continue 2;
			}
		}

		$report['files']++;

		foreach ($en as $key => $enValue) {
			$report['keys']++;

			if (!array_key_exists($key, $ru)) {
				checkAdd($report, 'errors', 'key', $ruPath, (string)$key, 'en-gb: ' . checkQuote($enValue));
			} elseif (is_string($enValue) && is_string($ru[$key])) {
				checkPhrase($report, $ruPath, (string)$key, $enValue, $ru[$key]);

				if (checkUnbalancedTags($enValue)) {
					checkAdd($report, 'errors', 'html', $enPath, (string)$key, 'не сходятся пары тегов: ' . implode(', ', checkUnbalancedTags($enValue)));
				}
			}
		}

		foreach (array_diff_key($ru, $en) as $key => $value) {
			checkAdd($report, 'errors', 'key', $enPath, (string)$key, 'есть только в ru-ru: ' . checkQuote($value));
		}
	}
}

function checkPhrase(array &$report, string $path, string $key, string $en, string $ru): void {
	if (checkIsEnglish($key, $en, $ru)) {
		checkAdd($report, 'errors', 'english', $path, $key, checkQuote($ru));
	}

	$enPlaceholders = checkPlaceholders($en);
	$ruPlaceholders = checkPlaceholders($ru);

	if ($enPlaceholders !== $ruPlaceholders) {
		checkAdd($report, 'errors', 'placeholder', $path, $key, 'en-gb: ' . (implode(' ', $enPlaceholders) ?: 'нет') . ', ru-ru: ' . (implode(' ', $ruPlaceholders) ?: 'нет'));
	}

	$unbalanced = checkUnbalancedTags($ru);

	if ($unbalanced && !checkUnbalancedTags($en)) {
		checkAdd($report, 'errors', 'html', $path, $key, 'не сходятся пары тегов: ' . implode(', ', $unbalanced));
	} elseif (checkTagNames($en) !== checkTagNames($ru) && !in_array($key, CHECK_TAGS_KNOWN[$path] ?? [], true)) {
		checkAdd($report, 'warnings', 'tags', $path, $key, 'en-gb: ' . (implode(' ', checkTagNames($en)) ?: 'нет') . ', ru-ru: ' . (implode(' ', checkTagNames($ru)) ?: 'нет'));
	}
}

/**
 * Фраза считается непереведённой, если совпадает с en-gb и в ней есть английское
 * слово, или если в ней нет кириллицы и есть два английских слова.
 */
function checkIsEnglish(string $key, string $en, string $ru): bool {
	if ($key === 'direction' || in_array($ru, CHECK_LATIN_ALLOWED, true) || preg_match('/\p{Cyrillic}/u', $ru)) {
		return false;
	}

	$text = strip_tags(preg_replace('/%(?:\d+\$)?[-+ 0#]*\d*(?:\.\d+)?[a-zA-Z%]|\{[^}]*\}|&[a-z]+;|https?:\S+/', ' ', $ru));
	preg_match_all('/[A-Za-z][A-Za-z\']*/', $text, $match);
	$words = array_values(array_filter($match[0], static function (string $word): bool {
		// Аббревиатуры (API, SKU, GDPR) и одиночные буквы не считаются словами
		return strlen($word) > 1 && $word !== strtoupper($word);
	}));

	if ($ru === $en) {
		foreach ($words as $word) {
			if (strlen($word) >= 3) {
				return true;
			}
		}

		return false;
	}

	return count($words) >= 2;
}

/** @return list<string> отсортированный набор подстановок sprintf */
function checkPlaceholders(string $value): array {
	preg_match_all('/%(?:\d+\$)?[-+ 0#]*\d*(?:\.\d+)?[bcdeEfFgGosuxX%]/', $value, $match);
	$list = $match[0];
	sort($list);

	return $list;
}

/** @return list<string> отсортированный список имён тегов, закрывающие с «/» */
function checkTagNames(string $value): array {
	preg_match_all('#<\s*(/?)\s*([a-zA-Z][a-zA-Z0-9]*)\b#', $value, $match, PREG_SET_ORDER);
	$list = [];

	foreach ($match as $tag) {
		$list[] = $tag[1] . strtolower($tag[2]);
	}

	sort($list);

	return $list;
}

/**
 * Парные теги, у которых не сходится число открывающих и закрывающих, плюс
 * обрывки вида «</p>p>»: закрывающий тег, сразу за которым имя тега и «>» без «<».
 *
 * @return list<string>
 */
function checkUnbalancedTags(string $value): array {
	$count = [];

	foreach (checkTagNames($value) as $tag) {
		$name = ltrim($tag, '/');

		if (in_array($name, CHECK_VOID_TAGS, true)) {
			continue;
		}

		$count[$name] = ($count[$name] ?? 0) + ($tag[0] === '/' ? -1 : 1);
	}

	$bad = [];

	foreach ($count as $name => $balance) {
		if ($balance !== 0) {
			$bad[] = $name . ($balance > 0 ? ' (не закрыт)' : ' (лишний закрывающий)');
		}
	}

	if (preg_match_all('#</[a-zA-Z][a-zA-Z0-9]*>\s*([a-zA-Z][a-zA-Z0-9]*)>#', $value, $match)) {
		foreach ($match[1] as $name) {
			$bad[] = '«' . $name . '>» без «<»';
		}
	}

	return $bad;
}

/**
 * Ключи, которые контроллер читает через $this->language->get('…'), а ни один
 * загруженный им файл ru-ru (и default.php) их не задаёт. Ключи с префиксом
 * динамической загрузки (load->language('…' . $code, 'extension')) пропускаются.
 */
function checkUsage(array &$report, string $reference, string $staging): void {
	$roots = [
		['admin', $reference . '/admin/controller', 'admin/controller/'],
		['catalog', $reference . '/catalog/controller', 'catalog/controller/'],
		['admin', $reference . '/extension/opencart/admin/controller', 'extension/opencart/admin/controller/'],
		['catalog', $reference . '/extension/opencart/catalog/controller', 'extension/opencart/catalog/controller/'],
	];
	$cache = [];
	$load = static function (string $app, string $route) use (&$cache, $staging): array {
		$file = $staging . '/' . $app . '/language/ru-ru/' . $route . '.php';

		if (!array_key_exists($file, $cache)) {
			$data = is_file($file) ? checkLoad($file) : [];
			$cache[$file] = is_array($data) ? $data : [];
		}

		return $cache[$file];
	};

	foreach ($roots as [$app, $dir, $label]) {
		if (!is_dir($dir)) {
			checkAdd($report, 'errors', 'usage', $label, '', 'в эталоне нет каталога ' . $dir);
			continue;
		}

		$default = $load($app, 'default');

		foreach (checkPhpFiles($dir) as $relative) {
			$source = (string)file_get_contents($dir . '/' . $relative);
			$path = $label . $relative;
			$defined = $default;

			preg_match_all("/(?:load->language|language->load)\(\s*'([a-z0-9_\/]+)'(?:\s*,\s*'([a-z_]*)')?(?:\s*,[^)]*)?\)/", $source, $loads, PREG_SET_ORDER);

			foreach ($loads as $call) {
				$prefix = isset($call[2]) && $call[2] !== '' ? $call[2] . '_' : '';

				foreach ($load($app, $call[1]) as $key => $value) {
					$defined[$prefix . $key] = $value;
				}
			}

			preg_match_all("/load->language\([^;]*?\.[^;]*?,\s*'([a-z_]+)'/", $source, $dynamic);
			$dynamicPrefixes = array_unique($dynamic[1]);

			preg_match_all("/language->get\(\s*'([a-z0-9_]+)'\s*\)/", $source, $gets);

			foreach (array_unique($gets[1]) as $key) {
				if (array_key_exists($key, $defined)) {
					continue;
				}

				foreach ($dynamicPrefixes as $prefix) {
					if (str_starts_with($key, $prefix . '_')) {
						continue 2;
					}
				}

				$level = in_array($key, CHECK_USAGE_WARN[$path] ?? [], true) ? 'warnings' : 'errors';
				checkAdd($report, $level, 'usage', $path, $key, 'ключ не задан в загружаемых файлах ru-ru');
			}
		}
	}
}

/**
 * Загружает файл фраз в отдельной области видимости.
 *
 * @return array<string, mixed>|string массив $_ или текст ошибки разбора
 */
function checkLoad(string $file) {
	$_ = [];
	ob_start();

	try {
		include $file;
	} catch (ParseError $error) {
		ob_end_clean();

		return 'строка ' . $error->getLine() . ': ' . $error->getMessage();
	}

	ob_end_clean();

	return is_array($_) ? $_ : [];
}

/** @return list<string> пути .php относительно $dir, через «/», по алфавиту */
function checkPhpFiles(string $dir): array {
	$files = [];
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));

	foreach ($iterator as $item) {
		if ($item->isFile() && strtolower($item->getExtension()) === 'php') {
			$files[] = str_replace('\\', '/', substr($item->getPathname(), strlen($dir) + 1));
		}
	}

	sort($files);

	return $files;
}

function checkAdd(array &$report, string $level, string $type, string $path, string $key, string $detail): void {
	$report[$level][] = ['type' => $type, 'path' => $path, 'key' => $key, 'detail' => $detail];
}

function checkQuote($value): string {
	$text = is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE);

	if (mb_strlen($text) > 120) {
		$text = mb_substr($text, 0, 117) . '…';
	}

	return '«' . $text . '»';
}

/** Текст отчёта: сначала ошибки, затем предупреждения, в конце сводка. */
function checkFormat(array $report, string $reference): string {
	$names = [
		'file'        => 'нет файла',
		'syntax'      => 'ошибка PHP',
		'key'         => 'нет ключа',
		'english'     => 'не переведено',
		'placeholder' => 'подстановки',
		'html'        => 'битый HTML',
		'usage'       => 'ключ не задан',
		'tags'        => 'другие теги',
	];
	$lines = [];

	foreach (['errors' => 'ОШИБКА', 'warnings' => 'предупреждение'] as $level => $label) {
		foreach ($report[$level] as $item) {
			$lines[] = $label . ' [' . ($names[$item['type']] ?? $item['type']) . '] ' . $item['path'] . ($item['key'] !== '' ? ' [' . $item['key'] . ']' : '') . ': ' . $item['detail'];
		}
	}

	$lines[] = sprintf(
		'Проверка перевода против OpenCart %s: файлов %d, ключей %d, ошибок %d, предупреждений %d.',
		$reference,
		$report['files'],
		$report['keys'],
		count($report['errors']),
		count($report['warnings'])
	);

	return implode(PHP_EOL, $lines) . PHP_EOL;
}
