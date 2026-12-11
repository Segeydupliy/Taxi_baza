<?php
/**
 * All texts: [ sk, uk, en, ru ].
 *
 * @package TaxiBaza\Chat
 */

namespace TaxiBaza\Chat;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'tab'              => [ 'Správy', 'Повідомлення', 'Messages', 'Сообщения' ],
	'search'           => [ 'Hľadať v správach...', 'Пошук повідомлень...', 'Search messages...', 'Поиск сообщений...' ],
	'pick'             => [ 'Vyberte konverzáciu a prečítajte si ju.', 'Виберіть повідомлення, щоб прочитати його.', 'Select a conversation to read it.', 'Выберите сообщение, чтобы прочитать его.' ],
	'empty'            => [ 'Zatiaľ nemáte žiadne správy.', 'У вас поки немає повідомлень.', 'You have no messages yet.', 'У вас пока нет сообщений.' ],
	'empty_hint'       => [ 'Napíšte majiteľovi z ktoréhokoľvek inzerátu.', 'Напишіть власнику з будь-якого оголошення.', 'Write to an owner from any listing.', 'Напишите владельцу из любого объявления.' ],
	'placeholder'      => [ 'Napíšte správu...', 'Напишіть повідомлення...', 'Write a message...', 'Напишите сообщение...' ],
	'send'             => [ 'Odoslať', 'Надіслати', 'Send', 'Отправить' ],
	'online'           => [ 'Online', 'Онлайн', 'Online', 'Онлайн' ],
	'seen'             => [ 'Naposledy %s', 'Був(ла) %s', 'Last seen %s', 'Был(а) %s' ],
	'per_week'         => [ 'od %s€ / týždeň', 'від %s€ / тиждень', 'from %s€ / week', 'от %s€ / неделя' ],
	'block'            => [ 'Zablokovať', 'Заблокувати', 'Block', 'Заблокировать' ],
	'unblock'          => [ 'Odblokovať', 'Розблокувати', 'Unblock', 'Разблокировать' ],
	'delete'           => [ 'Odstrániť konverzáciu', 'Видалити розмову', 'Delete conversation', 'Удалить переписку' ],
	'report'           => [ 'Nahlásiť', 'Поскаржитися', 'Report', 'Пожаловаться' ],
	'back'             => [ 'Späť', 'Назад', 'Back', 'Назад' ],
	'you_blocked'      => [ 'Zablokovali ste tohto používateľa.', 'Ви заблокували цього користувача.', 'You have blocked this user.', 'Вы заблокировали этого пользователя.' ],
	'blocked_you'      => [ 'Nemôžete písať správy. Zdá sa, že vás zablokovali.', 'Ви не можете писати повідомлення. Схоже Вас заблокували.', 'You can\'t send messages. It looks like you have been blocked.', 'Вы не можете писать сообщения. Похоже, вас заблокировали.' ],
	'banned'           => [ 'Písanie správ vám bolo obmedzené moderátorom.', 'Модератор обмежив вам надсилання повідомлень.', 'A moderator has restricted your messages.', 'Модератор ограничил вам отправку сообщений.' ],
	'confirm_block'    => [ 'Zablokovať tohto používateľa? Nebude vám môcť písať.', 'Заблокувати цього користувача? Він не зможе вам писати.', 'Block this user? They won\'t be able to write to you.', 'Заблокировать этого пользователя? Он не сможет вам писать.' ],
	'confirm_delete'   => [ 'Odstrániť konverzáciu? Zmizne len u vás.', 'Видалити розмову? Вона зникне лише у вас.', 'Delete the conversation? It disappears only for you.', 'Удалить переписку? Она исчезнет только у вас.' ],
	'report_title'     => [ 'Nahlásiť konverzáciu', 'Поскаржитися на розмову', 'Report conversation', 'Пожаловаться на переписку' ],
	'report_reason'    => [ 'Dôvod', 'Причина', 'Reason', 'Причина' ],
	'reason_spam'      => [ 'Spam alebo reklama', 'Спам або реклама', 'Spam or advertising', 'Спам или реклама' ],
	'reason_fraud'     => [ 'Podvod', 'Шахрайство', 'Fraud', 'Мошенничество' ],
	'reason_abuse'     => [ 'Urážky', 'Образи', 'Abuse', 'Оскорбления' ],
	'reason_other'     => [ 'Iné', 'Інше', 'Other', 'Другое' ],
	'report_sent'      => [ 'Ďakujeme, moderátor to skontroluje.', 'Дякуємо, модератор перевірить.', 'Thank you, a moderator will check it.', 'Спасибо, модератор проверит.' ],
	'cancel'           => [ 'Zrušiť', 'Скасувати', 'Cancel', 'Отмена' ],
	'confirm'          => [ 'Potvrdiť', 'Підтвердити', 'Confirm', 'Подтвердить' ],
	'err_generic'      => [ 'Nepodarilo sa odoslať. Skúste znova.', 'Не вдалося надіслати. Спробуйте ще раз.', 'Could not send. Please try again.', 'Не удалось отправить. Попробуйте ещё раз.' ],
	'err_links'        => [ 'Odkazy na iné stránky nie sú v správach povolené.', 'Посилання на інші сайти в повідомленнях заборонені.', 'Links to other websites are not allowed in messages.', 'Ссылки на другие сайты в сообщениях запрещены.' ],
	'err_ads'          => [ 'Správa vyzerá ako reklama a nebola odoslaná.', 'Повідомлення схоже на рекламу і не надіслане.', 'The message looks like advertising and was not sent.', 'Сообщение похоже на рекламу и не отправлено.' ],
	'err_words'        => [ 'Správa obsahuje nevhodné výrazy.', 'Повідомлення містить неприпустимі слова.', 'The message contains inappropriate words.', 'Сообщение содержит недопустимые слова.' ],
	'err_rate'         => [ 'Posielate správy príliš rýchlo. Počkajte chvíľu.', 'Ви надсилаєте повідомлення занадто швидко. Зачекайте трохи.', 'You are sending messages too fast. Please wait a moment.', 'Вы отправляете сообщения слишком быстро. Подождите немного.' ],
	'err_long'         => [ 'Správa je príliš dlhá (max. %d znakov).', 'Повідомлення задовге (макс. %d символів).', 'The message is too long (max. %d characters).', 'Сообщение слишком длинное (макс. %d символов).' ],
	'err_own'          => [ 'Nemôžete písať sami sebe.', 'Ви не можете писати самі собі.', 'You can\'t message yourself.', 'Вы не можете писать самому себе.' ],
	'write_owner'      => [ 'Napísať do chatu', 'Написати в чат', 'Message in chat', 'Написать в чат' ],
	'login_to_write'   => [ 'Prihláste sa, aby ste mohli písať majiteľovi.', 'Увійдіть, щоб написати власнику.', 'Log in to message the owner.', 'Войдите, чтобы написать владельцу.' ],
	'request_intro'    => [ 'Žiadosť o prenájom', 'Заявка на оренду', 'Rental request', 'Заявка на аренду' ],
	'request_term'     => [ 'Doba prenájmu', 'Термін оренди', 'Rental period', 'Срок аренды' ],
	'request_start'    => [ 'Začiatok', 'Початок', 'Start', 'Начало' ],
	'request_exp'      => [ 'Prax', 'Стаж', 'Experience', 'Стаж' ],
	'today'            => [ 'Dnes', 'Сьогодні', 'Today', 'Сегодня' ],
	'deleted_listing'  => [ 'Inzerát bol odstránený', 'Оголошення видалено', 'Listing removed', 'Объявление удалено' ],
	'mail_subject'     => [ 'Nová správa od %s — TaxiBaza.sk', 'Нове повідомлення від %s — TaxiBaza.sk', 'New message from %s — TaxiBaza.sk', 'Новое сообщение от %s — TaxiBaza.sk' ],
	'mail_body'        => [ "Dobrý deň,\n\n%1\$s vám napísal(a) k inzerátu „%2\$s“:\n\n„%3\$s“\n\nOdpovedať: %4\$s\n\nUpozornenia na správy vypnete v kabinete → Nastavenia.", "Вітаємо!\n\n%1\$s написав(ла) вам щодо оголошення «%2\$s»:\n\n«%3\$s»\n\nВідповісти: %4\$s\n\nСповіщення про повідомлення можна вимкнути в кабінеті → Налаштування.", "Hello,\n\n%1\$s wrote to you about the listing \"%2\$s\":\n\n\"%3\$s\"\n\nReply: %4\$s\n\nYou can turn message notifications off in your cabinet → Settings.", "Здравствуйте!\n\n%1\$s написал(а) вам по объявлению «%2\$s»:\n\n«%3\$s»\n\nОтветить: %4\$s\n\nУведомления о сообщениях можно отключить в кабинете → Настройки." ],
	'notify_pref'      => [ 'Posielať e-mail o nových správach', 'Надсилати email про нові повідомлення', 'Email me about new messages', 'Присылать email о новых сообщениях' ],
	// Panel (moderation) — Slovak for the moderator, like the rest of /panel/.
	'mod_tab'          => [ 'Nahlásenia', 'Скарги', 'Reports', 'Жалобы' ],
	'mod_empty'        => [ 'Žiadne otvorené nahlásenia.', 'Немає відкритих скарг.', 'No open reports.', 'Нет открытых жалоб.' ],
	'mod_hide'         => [ 'Skryť správu', 'Приховати повідомлення', 'Hide message', 'Скрыть сообщение' ],
	'mod_restore'      => [ 'Obnoviť správu', 'Повернути повідомлення', 'Restore message', 'Вернуть сообщение' ],
	'mod_ban'          => [ 'Zakázať písanie', 'Заборонити писати', 'Ban from messages', 'Запретить писать' ],
	'mod_unban'        => [ 'Povoliť písanie', 'Дозволити писати', 'Allow messages', 'Разрешить писать' ],
	'mod_dismiss'      => [ 'Zamietnuť nahlásenie', 'Відхилити скаргу', 'Dismiss report', 'Отклонить жалобу' ],
	'hidden_msg'       => [ 'Správa bola skrytá moderátorom.', 'Повідомлення приховане модератором.', 'This message was hidden by a moderator.', 'Сообщение скрыто модератором.' ],
];
