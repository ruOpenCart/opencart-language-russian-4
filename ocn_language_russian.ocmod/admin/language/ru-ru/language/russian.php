<?php
// Heading
$_['heading_title'] = 'Русский язык';

// Text
$_['text_extension'] = 'Расширения';
$_['text_success'] = 'Успех: Вы изменили русский язык!';
$_['text_edit'] = 'Редактировать русский язык';
$_['text_default'] = 'Задать по умолчанию';
$_['text_preset_none'] = '— не выбран —';
$_['text_preset_bryansk'] = 'Брянск';
$_['text_preset_moscow'] = 'Москва';
$_['text_preset_russia'] = 'Россия';
$_['text_zone_select'] = '— выберите регион —';
$_['text_value_country'] = 'Российская Федерация';
$_['text_value_zone'] = 'Брянская область';
$_['text_value_zone_moscow'] = 'Москва';
$_['text_value_timezone'] = 'Европа/Москва (+03:00)';
$_['text_value_language'] = 'Русский';
$_['text_value_language_admin'] = 'Русский';
$_['text_value_currency'] = 'Российский рубль';

// Entry
$_['entry_status'] = 'Статус';
$_['entry_version'] = 'Версия';
$_['text_repository'] = 'Репозиторий';
$_['text_forum'] = 'Форум';
$_['text_site'] = 'Официальный сайт';
$_['entry_preset'] = 'Пресет';
$_['entry_preset_country'] = 'Страна';
$_['entry_preset_zone'] = 'Регион';
$_['entry_preset_timezone'] = 'Часовой пояс';
$_['entry_preset_language'] = 'Язык витрины';
$_['entry_preset_language_admin'] = 'Язык администратора';
$_['entry_preset_currency'] = 'Валюта';

// Help
$_['help_preset'] = 'Свитч включён, если в магазине уже стоит это значение. «Брянск» подставляет Брянскую область, «Москва» — Москву. «Россия» сбрасывает регион в «не выбрано» и не меняет регион магазина. Пустой список тоже не меняет регион. При сохранении записываются включённые пункты и выбранный регион.';

// Error
$_['error_permission'] = 'Предупреждение: У вас нет прав на изменение русского языка!';
$_['error_preset'] = 'Выберите пресет, чтобы применить включённые пункты.';
$_['error_country'] = 'Страна с кодом RU не найдена в базе.';
$_['error_zone'] = 'Регион с кодом %s не найден для страны RU.';
$_['error_zone_select'] = 'Выберите регион из списка субъектов РФ.';
$_['error_translation'] = 'Отметьте строки с непустым именем, чтобы обновить перевод.';
$_['error_translation_language'] = 'Язык ru-ru не найден, перевод справочника записать нельзя.';

// Tabs
$_['tab_status'] = 'Статус';
$_['tab_setting'] = 'Настройки';
$_['tab_translation'] = 'Локализация';

// Translation
$_['text_translation'] = 'Кнопка «Перевести» записывает только включённые строки. Пустое имя пропускается. Описания en-gb не меняются.';
$_['text_translation_currency'] = 'Название валюты одно на все языки.';
$_['text_translation_success'] = 'Успех: отмеченные строки переведены.';
$_['text_group_country'] = 'Страна';
$_['text_group_region'] = 'Регионы';
$_['text_group_length'] = 'Длина';
$_['text_group_weight'] = 'Вес';
$_['text_group_stock'] = 'Склад';
$_['text_group_order'] = 'Заказы';
$_['text_group_return'] = 'Возвраты';
$_['text_group_return_status'] = 'Статус';
$_['text_group_return_action'] = 'Действие';
$_['text_group_return_reason'] = 'Причина';
$_['text_group_subscription'] = 'Подписки';
$_['text_group_customer'] = 'Группы покупателей';
$_['text_group_currency'] = 'Валюта';
$_['column_code'] = 'Код';
$_['column_current'] = 'Сейчас';
$_['column_new'] = 'Новое имя';
$_['column_title'] = 'Название';
$_['column_unit'] = 'Единица';
$_['column_description'] = 'Описание';
$_['entry_translation_all'] = 'Включить перевод всех таблиц';
$_['button_translate'] = 'Перевести';
$_['button_check_update'] = 'Проверить обновление';
$_['text_update_available'] = 'Доступна версия %s';
$_['text_update_tag'] = 'Есть обновления %s, но официального релиза не было.';
$_['text_update_current'] = 'Установлена последняя версия';
$_['error_update'] = 'Не удалось проверить обновление.';
$_['error_update_link'] = 'Ссылка репозитория не подходит для проверки обновления.';
$_['tab_update'] = 'Обновление';
$_['entry_version_installed'] = 'Установленная версия';
$_['entry_version_available'] = 'Доступная версия';
$_['button_compare'] = 'Проверить файлы';
$_['button_upgrade'] = 'Обновить';
$_['column_file'] = 'Файл';
$_['column_change'] = 'Изменение';
$_['text_file_changed'] = 'Изменён';
$_['text_file_added'] = 'Новый';
$_['text_file_removed'] = 'Удалён';
$_['text_update_help'] = 'Обновление скачивает отличающиеся файлы более новой версии и удаляет из расширения файлы, которых в ней нет. Язык магазина и записи в базе не удаляются.';
$_['text_update_checking'] = 'Проверка доступной версии…';
$_['text_update_not_newer'] = 'Нет более новой версии. Файлы не сравнивались.';
$_['text_update_same'] = 'Файлы совпадают с более новой версией.';
$_['text_upgrade_success'] = 'Успех: файлы расширения обновлены. Изменённых: %s, новых: %s, удалённых: %s.';
$_['error_update_files'] = 'Не удалось сравнить файлы расширения.';
$_['error_upgrade'] = 'Не удалось скачать обновление. Установленные файлы не изменены.';
$_['error_upgrade_write'] = 'Не удалось записать обновление.';

$_['error_currency'] = 'Валюта RUB не найдена. Добавьте её в Локализация → Валюты.';
$_['error_language'] = 'Язык с кодом ru-ru не найден.';
