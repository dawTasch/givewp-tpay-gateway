<?php
/**
 * Standalone test of DonorLockdown (no WordPress needed).
 * Run: php tests/DonorLockdownTest.php   (or: bin/test.sh)
 */

define('ABSPATH', '/');
$GLOBALS['admin'] = false;
$GLOBALS['removed'] = [];

function current_user_can($c) { return $GLOBALS['admin']; }
function remove_all_actions($h) { $GLOBALS['removed'][] = $h; }
function rest_authorization_required_code() { return 401; }
function rest_convert_error_to_response($e) { return $e; }
function __($s, $d = null) { return $s; }
class WP_Error { public $data; public function __construct($c, $m, $d) { $this->data = $d; } }

require __DIR__ . '/../ostoja-tpay-givewp/src/DonorLockdown.php';

use OstojaTpayGiveWP\DonorLockdown as L;

$failed = 0;
function check(string $name, bool $ok): void
{
    global $failed;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n";
    $failed += $ok ? 0 : 1;
}
function rest(string $route)
{
    $request = new class($route) {
        private $r;
        public function __construct($r) { $this->r = $r; }
        public function get_route() { return $this->r; }
    };
    return L::restrictRest(null, null, $request);
}

check('empty login prevents account creation', L::preventUserCreation(['user_login' => 'a', 'user_email' => 'b'])['user_login'] === '');

$manager = ['read' => true, 'view_give_reports' => true, 'manage_give_settings' => true, 'edit_give_payments' => true];
check('non-admin loses GiveWP capabilities only', L::restrictCapabilities($manager) === ['read' => true]);
$administrator = $manager + ['manage_options' => true];
check('admin keeps all capabilities', L::restrictCapabilities($administrator) === $administrator);

foreach (['/givewp/v3/donors', '/givewp/v3/donations', '/give-api/v2/donor-dashboard/login', '/give/v1/x', '/GiveWP/v3/donors', '/wp/v2/give_forms', '/wp/v2/give_forms/5'] as $route) {
    $r = rest($route);
    check("REST closed for visitors: $route", $r instanceof WP_Error && $r->data['status'] === 401);
}
check('other REST routes untouched', rest('/wp/v2/posts') === null && rest('/given/v1') === null);

L::removeAccountActions();
check('login actions removed', !array_diff(
    ['give_user_login', 'give_user_register', 'wp_ajax_nopriv_give_get_donor_comments'],
    $GLOBALS['removed']
));

$GLOBALS['admin'] = true;
check('REST open for admin', rest('/givewp/v3/donors') === null);

echo $failed ? "\n$failed test(s) failed.\n" : "\nAll tests passed.\n";
exit($failed ? 1 : 0);
