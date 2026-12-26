# Русский язык для OpenCart 4

> **Вы используете это ПО на свой страх и риск. Автор не несёт никакой ответственности**
>
> Замена переводов и ЧПУ может изменить тексты и адреса страниц. Сначала проверьте действие на тестовом магазине. Применяйте изменения в действующем магазине, только если понимаете последствия. Перед опасной операцией сделайте независимую резервную копию файлов и базы данных.
>
> **You use this software at your own risk. The author accepts no liability whatsoever.**
>
> Replacing translations and SEO URLs can change page text and addresses. Test the action on a test store first. Proceed on a live store only if you understand the consequences. Make an independent backup of the files and database before any destructive action.

## Русификатор 4.1.0.4.RE13

[Скачать выпуск](https://github.com/ruOpenCart/opencart-language-russian-4/releases/tag/4.1.0.4.RE13) · [Инструкция](https://opencart.name/start/russian-language)

- Для нового магазина выберите `ocn_language_russian.install.zip`.
- Для установленного магазина выберите `ocn_language_russian.ocmod.zip`.

### Обновление установленного пакета

В настройках русского языка откройте вкладку **Версия** (в прежних выпусках **Обновление**). В таблице видны версии пакета, OCN Kit, OpenCart и PHP. Наведите указатель на название для подсказки. Кнопки GitHub и документации открывают соответствующие страницы в новых вкладках. Проверка версии сама по себе файлы не меняет. Сравните файлы кнопкой **Проверить файлы**. Перед нажатием **Обновить** сохраните свои правки отдельно. Обновление заменяет изменённые файлы и удаляет из папки пакета файлы, которых нет в новой версии. В старых выпусках дополнительного запроса подтверждения может не быть.

Если запись прервалась, остановите обновление и сверьте файлы с независимой резервной копией. Вкладка **Восстановление** возвращает английские данные и не откатывает версию пакета.

**Updating an installed package.** Check the file list before updating. Modified files may be overwritten and files absent from the new package may be deleted. Back up your customizations separately. Older releases may proceed without another confirmation. If the update stops midway, compare the files with your backup before retrying.

## Переведены папки

- admin
- catalog
- install

## Установка

### Инструкции

- [Инструкция по установке русификатора в OpenCart 4 на форуме](https://forum.opencart.name/threads/Установка-русификатора-в-opencart-4.216/)

### Установка русификатора для OpenCart 4 через установщик

- Заходим в админ панель опенкарт
- Переходим в пункт **Extensions -> Installer**
- Нажимаем кнопку _Upload_ в правом верхнем углу
- Выбираем для установки окмод с русским языком **ocn_language_russian.ocmod.zip**
- После успешной загрузки русификатора
  - Появится зеленое сообщение в правом верхнем углу
  - Появится расширение _[OCN] OpenCart Language Russian_ в списке **Installed Extensions**
- В строке загруженного расширения с русским языком нажимаем на плюс для его установки
- После окончания установки в разделе **Install Progress** вы увидите сообщение с успешной установкой
- Далее переходим в пункт **Extensions -> Extensions**
- Выбираем в списке типов расширений тип **Languages** (Языки)
- В строке с **Russian Language** в действиях нажимаем кнопку **Install** (зеленая кнопка с плюсом) для установки языка
- После сообщения об успешной установки переходим в редактирования языкового расширения по кнопке Edit (синяя кнопка с карандашом)
- Переводим переключатель статуса в активное состояние и нажимаем сохранить
- Далее переходим в пункт **System -> Settings**
- Заходим в настройки нужного магазина
- Переходим на вкладку _Local_
  - Для установки русского языка для витрины магазина выбираем в пункте _Language: Russian_
  - Для установки русского языка для админки магазина выбираем в пункте _Administration Language: Russian_
  - И нажимаем сохранить
- После сообщения об успешном сохранении настроек обновить страницу и можно проверять работу языка

### Совместимые версии OpenCart

- Минимальная версия — 4.1.0.0.
- Проверено на 4.1.0.4 со штатной темой и AI Simple.

### Ресурсы

- [OpenCart](https://opencart.com/)
- [Русскоязычное сообщество](https://forum.opencart.name/)
- [Тема поддержки перевода](https://forum.opencart.name/threads/Русский-язык-для-opencart-4.192/)
