<?php
/**
 * Integration checks for TaxiBaza Chat. Run inside a test WordPress (never on live):
 *   php tests/run.php /path/to/wp-load.php
 *
 * Creates two throw-away users, a listing and a thread, and removes them at the end.
 */

if ( empty( $argv[1] ) || ! is_file( $argv[1] ) ) {
	fwrite( STDERR, "usage: php tests/run.php /path/to/wp-load.php\n" );
	exit( 2 );
}
require $argv[1];

use TaxiBaza\Chat\{Access, DB, Filter, I18n, Moderation, Notify, Store};

$fail = 0;
$ok   = 0;
function check( string $name, bool $cond ): void {
	global $fail, $ok;
	if ( $cond ) {
		$ok++;
	} else {
		$fail++;
		echo "FAIL: {$name}\n";
	}
}

global $wpdb;
$settings_before = get_option( Access::OPTION );

// --- Filter ---------------------------------------------------------------
$clean = [
	'Dobrý deň! Je auto voľné od 20.5.?',
	'Škoda Octavia 1.6 TDI, 220 €/týždeň',
	'Добрий день, авто ще вільне? Мій номер +421 900 123 456',
	'Pošlite mi to na jan.novak@gmail.com prosím',
	'Pozrite https://www.taxibaza.sk/avto/skoda/ a taxibaza.sk/flotily/',
	'Ok. Zajtra o 9.30 v Bratislave.',
];
foreach ( $clean as $t ) {
	check( 'clean: ' . $t, '' === Filter::check_text( $t ) );
}
$bad = [
	'Pozrite www.example.com'                         => 'err_links',
	'https://bazos.sk/auto/123'                       => 'err_links',
	'lacnejšie tu: bit.ly/abc'                        => 'err_links',
	'Pidpyshis t.me/somechannel'                      => 'err_links',
	'Підпишіться на наш канал, там все є'               => 'err_ads',
	'Use promo code TAXI10'                           => 'err_ads',
	'Earn 200 $ daily from home'                      => 'err_ads',
	'Online casino bonus'                             => 'err_words',
	''                                                => 'err_generic',
	str_repeat( 'a', Filter::MAX_LEN + 1 )            => 'err_long',
];
foreach ( $bad as $t => $want ) {
	check( 'bad: ' . mb_substr( (string) $t, 0, 40 ) . " → {$want}", $want === Filter::check_text( (string) $t ) );
}

// --- Users, listing, settings ---------------------------------------------
$suffix = wp_generate_password( 6, false );
$owner  = wp_insert_user( [ 'user_login' => "tbc_o_{$suffix}", 'user_pass' => wp_generate_password(), 'user_email' => "o_{$suffix}@example.test", 'first_name' => 'Peter', 'last_name' => 'Novák', 'role' => 'subscriber' ] );
$driver = wp_insert_user( [ 'user_login' => "tbc_d_{$suffix}", 'user_pass' => wp_generate_password(), 'user_email' => "d_{$suffix}@example.test", 'first_name' => 'Ivan', 'last_name' => 'Koval', 'role' => 'subscriber' ] );
$listing = wp_insert_post( [ 'post_type' => 'car_listing', 'post_status' => 'publish', 'post_title' => 'Test chat car ' . $suffix, 'post_author' => $owner ] );
check( 'fixtures', $owner > 0 && $driver > 0 && $listing > 0 );

update_option( Access::OPTION, [ 'mode' => 'testers', 'testers' => [ $owner ] ] );
check( 'testers: owner on', Access::enabled_for( $owner ) );
check( 'testers: driver off', ! Access::enabled_for( $driver ) );
update_option( Access::OPTION, [ 'mode' => 'off' ] );
check( 'off: owner off', ! Access::enabled_for( $owner ) );
update_option( Access::OPTION, [ 'mode' => 'all' ] );
check( 'all: driver on', Access::enabled_for( $driver ) );
check( 'short name', 'Ivan K.' === Access::name( $driver ) );

// --- Rate limits (counter hook) -------------------------------------------
Filter::$counter = static fn( $u, $s ) => MINUTE_IN_SECONDS === $s ? Filter::PER_MINUTE : 0;
check( 'rate: per minute', 'err_rate' === Filter::check_rate( $driver ) );
Filter::$counter = static fn( $u, $s ) => DAY_IN_SECONDS === $s ? Filter::PER_DAY_NEW : 0;
check( 'rate: new account per day', 'err_rate' === Filter::check_rate( $driver ) );
Filter::$counter = static fn( $u, $s ) => 1;
check( 'rate: normal', '' === Filter::check_rate( $driver ) );
Filter::$counter = null;

// --- Thread flow ----------------------------------------------------------
$tid = Store::find_or_create( $listing, $driver, $owner );
check( 'thread created', $tid > 0 );
check( 'same thread reused', $tid === Store::find_or_create( $listing, $driver, $owner ) );
check( 'other()', $owner === Store::other( $tid, $driver ) );

$m1 = Store::send( $tid, $driver, 'Dobrý deň, je auto voľné?' );
check( 'send ok', is_int( $m1 ) && $m1 > 0 );
$err = Store::send( $tid, $driver, 'pozri www.example.com' );
check( 'send blocked by filter', 'err_links' === $err );
check( 'owner unread 1', 1 === Store::unread_total( $owner ) );
$list = Store::threads_for( $owner );
check( 'owner sees thread', 1 === count( $list ) && $tid === $list[0]['id'] && 1 === $list[0]['unread'] );
check( 'search by name', 1 === count( Store::threads_for( $owner, 'ivan' ) ) );
check( 'search by text', 1 === count( Store::threads_for( $owner, 'voľné' ) ) );
check( 'search miss', 0 === count( Store::threads_for( $owner, 'zzzz' ) ) );

$msgs = Store::messages( $tid, $driver );
check( 'driver sees own message unread-by-other', 1 === count( $msgs ) && $msgs[0]['mine'] && ! $msgs[0]['read'] );
Store::mark_read( $tid, $owner, $m1 );
check( 'owner unread 0', 0 === Store::unread_total( $owner ) );
$msgs = Store::messages( $tid, $driver );
check( 'read tick for driver', $msgs[0]['read'] );

// Block.
Store::set_block( $tid, $owner, true );
check( 'blocked: driver cannot write', '' !== Store::write_block( $tid, $driver ) );
check( 'blocked: owner cannot write', '' !== Store::write_block( $tid, $owner ) );
check( 'blocked: send refused', 'blocked_you' === Store::send( $tid, $driver, 'haló?' ) );
Store::set_block( $tid, $owner, false );
check( 'unblocked', '' === Store::write_block( $tid, $driver ) );

// Ban.
update_user_meta( $driver, Access::BANNED, 1 );
check( 'banned cannot write', '' !== Store::write_block( $tid, $driver ) );
delete_user_meta( $driver, Access::BANNED );

// Hide for one side; comes back on a new message.
Store::hide( $tid, $driver );
check( 'hidden for driver', 0 === count( Store::threads_for( $driver ) ) );
check( 'still there for owner', 1 === count( Store::threads_for( $owner ) ) );
$m2 = Store::send( $tid, $owner, 'Áno, je voľné.' );
$dl = Store::threads_for( $driver );
check( 'reappears with only new messages', 1 === count( $dl ) && 1 === count( Store::messages( $tid, $driver ) ) );

// Report → moderation queue.
$before = Moderation::open_count();
$rid    = Store::report( $tid, $driver, 'spam', (int) $m2 );
check( 'report saved', $rid > 0 && Moderation::open_count() === $before + 1 );

// --- E-mail notifications ---------------------------------------------------
$mails = [];
$hook  = static function ( $a ) use ( &$mails ) {
	$mails[] = $a;
	return $a;
};
add_filter( 'wp_mail', $hook, 1 );
update_user_meta( $driver, 'tbc_lang', 'uk' );
$wpdb->update( DB::t( 'messages' ), [ 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 600 ) ], [ 'id' => (int) $m2 ] ); // phpcs:ignore
$mails = [];
Notify::run();
$to_driver = array_values( array_filter( $mails, static fn( $a ) => $a['to'] === "d_{$suffix}@example.test" ) );
check( 'mail sent to driver', 1 === count( $to_driver ) );
check( 'mail in driver language (uk)', $to_driver && sprintf( I18n::t( 'mail_subject', 'uk' ), Access::name( $owner ) ) === $to_driver[0]['subject'] );
check( 'mail has link to thread', $to_driver && str_contains( $to_driver[0]['message'], 'thread=' . $tid ) );
$mails = [];
Notify::run();
check( 'no second mail for same message', 0 === count( array_filter( $mails, static fn( $a ) => $a['to'] === "d_{$suffix}@example.test" ) ) );

$m3 = Store::send( $tid, $owner, 'Ešte jedna správa.' );
$wpdb->update( DB::t( 'messages' ), [ 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 600 ) ], [ 'id' => (int) $m3 ] ); // phpcs:ignore
$mails = [];
Notify::run();
check( 'max one mail per hour per thread', 0 === count( array_filter( $mails, static fn( $a ) => $a['to'] === "d_{$suffix}@example.test" ) ) );

update_user_meta( $owner, Access::NO_MAIL, 1 );
$m4 = Store::send( $tid, $driver, 'Ďakujem.' );
$wpdb->update( DB::t( 'messages' ), [ 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 600 ) ], [ 'id' => (int) $m4 ] ); // phpcs:ignore
$mails = [];
Notify::run();
check( 'opt-out respected', 0 === count( array_filter( $mails, static fn( $a ) => $a['to'] === "o_{$suffix}@example.test" ) ) );
remove_filter( 'wp_mail', $hook, 1 );

// --- Cleanup ----------------------------------------------------------------
foreach ( [ 'messages', 'participants', 'reports' ] as $tbl ) {
	$wpdb->delete( DB::t( $tbl ), [ 'thread_id' => $tid ] ); // phpcs:ignore
}
$wpdb->delete( DB::t( 'threads' ), [ 'id' => $tid ] ); // phpcs:ignore
wp_delete_post( $listing, true );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $owner );
wp_delete_user( $driver );
false === $settings_before ? delete_option( Access::OPTION ) : update_option( Access::OPTION, $settings_before );

echo "{$ok} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
