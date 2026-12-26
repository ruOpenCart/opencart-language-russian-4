# Перевод и релиз русификатора

Как исправлять перевод, проверять его, синхронизировать с Crowdin и выпускать релиз. Сборка архивов описана в `BUILD.md`.

## Откуда берутся фразы

```text
Crowdin (проект opencart-ru, ветка lang-v4)
   ⇅  GitHub-интеграция: исходники en-gb из lang-v4, перевод обратно PR из l10n_lang-v4
ветка lang-v4 форка github.com/ruOpenCart/opencart
   ↓  php build.php --copy / --tag
ocn_language_russian.ocmod в этом репозитории → архивы в dist/ → релиз на GitHub
```

Перевод живёт в Crowdin и в ветке `lang-v4`. Файлы фраз в `ocn_language_russian.ocmod/` — копия, её перезаписывает `build.php --copy`. Поэтому фразы правят в `lang-v4`, а не в пакете. Правка, которой нет в Crowdin, вернётся к старому значению со следующим PR от Crowdin.

## Подготовка

Один раз на машине.

1. Рабочее дерево ветки `lang-v4` рядом с форком. Из него `build.php` берёт SQL для архива с нуля, а `tools/crowdin.php` — файлы ru-ru:

   ```text
   git -C D:/OSPanel/home/opencart worktree add ../opencart-lang-v4 lang-v4
   ```

2. Теги OpenCart в форке. С ними сверяется перевод:

   ```text
   git -C D:/OSPanel/home/opencart fetch upstream --tags
   ```

3. `.env` в корне этого репозитория: скопировать `.env.example` и заполнить пути. Для Crowdin нужны ещё две строки:

   ```text
   CROWDIN_TOKEN=...
   CROWDIN_PROJECT_ID=...
   ```

   Токен: crowdin.com → аватар → **Account Settings** → **API** → **New Token**. Доступы: **Projects** (чтение), **Source files & strings** (чтение), **Translations** (чтение и запись). Срок лучше короткий, после работы токен отзывают там же. ID проекта: проект в Crowdin → **Tools** → **API** → **Project ID**. Файл `.env` не коммитится, токен в чат и в коммиты не попадает.

4. `gh` для релизов. Организация ruOpenCart не принимает fine-grained токены сроком больше 366 дней, поэтому вход через браузер:

   ```text
   gh auth login --hostname github.com --web
   ```

## Исправление перевода

1. Править файлы в рабочем дереве `lang-v4`:
   - русские фразы — в `upload/**/language/ru-ru/`;
   - ключ, который код запрашивает, а в `en-gb` его нет, — добавить и в `en-gb`, и в `ru-ru`. Тогда Crowdin получит его как новую строку.

2. Проверить. `--check` читает закоммиченное состояние ветки, поэтому сначала коммит:

   ```text
   git -C D:/OSPanel/home/opencart-lang-v4 commit -am "..."
   php build.php --check
   ```

   Ошибок должно быть 0. Что проверяется, описано в `BUILD.md`, раздел «Проверка перевода».

3. Запушить ветку. Crowdin подтянет новые исходники `en-gb`:

   ```text
   git -C D:/OSPanel/home/opencart-lang-v4 push origin lang-v4
   ```

4. Дождаться синхронизации Crowdin: новые строки видны в проекте или Crowdin открыл PR из `l10n_lang-v4`. PR пока не сливать.

5. Загрузить исправленные файлы ru-ru в Crowdin как одобренный перевод. `--since` — коммит ветки до правок. Без `--yes` команда только показывает, что куда пойдёт:

   ```text
   php tools/crowdin.php status
   php tools/crowdin.php upload --since=<коммит>
   php tools/crowdin.php upload --since=<коммит> --yes
   ```

   Отдельные файлы можно перечислить вместо `--since`: `php tools/crowdin.php upload upload/admin/language/ru-ru/common/login.php --yes`. Файл без исходника в Crowdin пропускается с пояснением: обычно это остаток старой версии OpenCart, который код не использует.

6. Сверить Crowdin с веткой по тем же файлам. Каждый файл выгружается из Crowdin отдельно и сравнивается по ключам:

   ```text
   php tools/crowdin.php compare --since=<коммит>
   ```

   Расхождений должно быть 0. Тогда следующий PR от Crowdin правки не откатит.

   Без `--since` команда сверяет всю ветку по сборке выгрузки Crowdin и печатает время сборки. Crowdin отдаёт прежнюю сборку, пока не заметит изменений, а загрузка перевода её не обновляет. Сразу после загрузки полная сверка покажет старые значения, поэтому свежие правки проверяют через `--since`.

   Пути в выгрузке Crowdin бывают разными: часть файлов идёт по своему шаблону (три файла API — в `api/sale/`), часть — по пути по умолчанию `ru/upload/.../en-gb/...`. Полная сверка сопоставляет каждый файл выгрузки с исходником Crowdin, а не по совпадению пути. Файл, который не удалось сопоставить, она показывает отдельно.

## PR от Crowdin

Перед слиянием PR из `l10n_lang-v4` в `lang-v4` проверить, что он меняет на самом деле:

```text
git -C D:/OSPanel/home/opencart-lang-v4 fetch origin lang-v4 l10n_lang-v4
git -C D:/OSPanel/home/opencart-lang-v4 diff --stat origin/lang-v4...origin/l10n_lang-v4
```

Три точки сравнивают с точкой ответвления. Две точки (`origin/lang-v4 origin/l10n_lang-v4`) показывают всё, что появилось в `lang-v4` после ответвления ветки Crowdin, как удаление: ключи `en-gb`, `opencart-ru-ru.sql` и другое. Это не изменения PR.

Что будет в `lang-v4` после слияния, без самого слияния:

```text
git -C D:/OSPanel/home/opencart-lang-v4 merge-tree --write-tree origin/lang-v4 origin/l10n_lang-v4
git -C D:/OSPanel/home/opencart-lang-v4 diff --stat origin/lang-v4 <дерево из предыдущей команды>
```

Пустой diff — слияние ничего не меняет. Если `merge-tree` сообщает о конфликтах или diff откатывает правки, сначала загрузить перевод в Crowdin (`tools/crowdin.php upload`) и дождаться обновления PR.

После слияния обновить рабочее дерево: `git -C D:/OSPanel/home/opencart-lang-v4 pull`.

## Релиз

1. Собрать, проверить, закоммитить версию и поставить тег. Номер — версия OpenCart и порядковый `RE`:

   ```text
   php build.php 4.1.0.4.RE10 --tag=4.1.0.4.RE10
   ```

   Сборка с ошибками проверки перевода не создаёт ни коммит, ни тег. Архивы ложатся в `dist/`. После тега сборщик сверяет `ocn_language_russian.ocmod.zip` с деревом тега и записывает SHA-256 обоих архивов в `dist/SHA256SUMS`. Суммы можно приложить к тексту релиза.

2. Запушить ветку и тег пакета:

   ```text
   git push origin main refs/tags/4.1.0.4.RE10
   ```

3. Создать релиз на GitHub и приложить оба архива. Текст — коротко, что изменилось, и две строки про архивы:

   ```text
   ocn_language_russian.install.zip - для установки с нуля на русском языке
   ocn_language_russian.ocmod.zip - для добавления русского языка на уже установленный магазин
   ```

   ```text
   gh release create 4.1.0.4.RE10 --repo ruOpenCart/opencart-language-russian-4 --title 4.1.0.4.RE10 --notes-file notes.md dist/ocn_language_russian.install.zip dist/ocn_language_russian.ocmod.zip
   ```

   Без `gh`: GitHub → **Releases** → **Draft a new release** → тег → текст → архивы.

Если тег ещё не запушен, а в релиз нужно добавить коммиты, тег переносят на новый коммит с тем же сообщением:

```text
git tag -f -a 4.1.0.4.RE10 -m "4.1.0.4.RE10" HEAD
```

Запушенный тег не переносят: выпускают следующий номер.

## Проверка на локальном магазине

Локальный стек — `docker compose` в корне форка, магазин на http://localhost:8088. Установленная копия расширения — `upload/extension/ocn_language_russian` (в git не попадает). Чтобы проверить правку без переустановки, скопировать туда пакет:

```text
cp -r ocn/language/ocn_language_russian.ocmod/. upload/extension/ocn_language_russian/
```

Страницы, где видны частые ошибки перевода:

- карточка товара: `index.php?route=product/product&product_id=40&language=ru-ru` — «Бренд:», «Код товара:», «Наличие:»;
- корзина: `index.php?route=checkout/cart&language=ru-ru` — итоги, доставка, купон;
- блог: `index.php?route=cms/blog&language=ru-ru` — сортировка по рейтингу;
- неудачная оплата: `index.php?route=checkout/failure&language=ru-ru` — HTML без обрывков.

Если база пустая (например, после переустановки Docker: MySQL хранит данные в анонимном томе), OpenCart ставится заново той же командой, что в `docker-compose.yml`:

```text
docker compose exec opencart bash -c 'cd /var/www/html && php install/cli_install.php install --username "$OPENCART_ADMIN_USERNAME" --password "$OPENCART_ADMIN_PASSWORD" --email "$OPENCART_ADMIN_EMAIL" --http_server "$OPENCART_HTTP_SERVER" --db_driver "$DB_DRIVER" --db_hostname "$DB_HOSTNAME" --db_username "$DB_USERNAME" --db_password "$DB_PASSWORD" --db_database "$DB_DATABASE" --db_port "$DB_PORT" --db_prefix "$DB_PREFIX"'
```

Затем русификатор ставится из `dist/ocn_language_russian.ocmod.zip` через **Расширения → Установщик** и включается в **Расширения → Расширения → Языки**.

## Неполадки

- **`SSL certificate problem` в `tools/crowdin.php`.** PHP на Windows не знает корневых сертификатов, а Kaspersky подписывает HTTPS своим корнем. Скрипт проверяет сертификаты по хранилищу Windows (`CURLSSLOPT_NATIVE_CA`); проверку не отключать.
- **`gh`: «forbids access via a fine-grained personal access tokens…».** Войти заново: `gh auth login --web`.
- **`build.php`: «Ветка … не открыта в рабочем дереве».** Нет рабочего дерева ветки из `OPENCART_BRANCH`, см. «Подготовка».
- **`build.php`: «В форке нет тега … для проверки перевода».** `git fetch upstream --tags` или `CHECK_REFERENCE` в `.env`.
