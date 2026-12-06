<?php
/**
 *
 * @package Kleeja
 * @copyright (c) 2007 Kleeja.net
 * @license ./docs/license.txt
 *
 */

//no for directly open
if (!defined('IN_COMMON')) {
    exit();
}

class usrcp
{
    //the longest login, one year, whatever the login form sends
    public const MAX_LOGIN_SECONDS = 31536000;

    //how long the link of the mail of a forgotten password works, one hour, the words of the mail say so too
    public const RESET_LINK_SECONDS = 3600;

    /**
     * the user of this request: id, group_id, name, mail and last_visit, a guest has only an id and a group.
     * A guest who logs in is replaced here, the constants USER_ID and the others can not be defined again
     */
    private array $current_user = [];

    //the password was right, but the email is not verified yet, see normal()
    private bool $mail_unverified = false;

    public function data(
        string $name,
        string $pass,
        bool $hashed = false,
        int $expire = 86400,
        bool $loginadm = false,
    ): bool {
        //expire, one day when nothing is given
        $expire = time() + min((int) $expire > 0 ? (int) $expire : 86400, self::MAX_LOGIN_SECONDS);
        $name = trim($name);
        $pass = trim($pass);

        $return_now = $login_status = false;

        extract(runHook('data_func_usr_class', get_defined_vars()));

        //normal, when no plugin of another user system did it
        $logged_in = $return_now ? $login_status : $this->normal($name, $pass, $expire, $hashed, $loginadm);

        //a login with the password, not the cookie of every visit, gets a new session id
        if ($logged_in && !$hashed) {
            $this->new_session();
        }

        return $logged_in;
    }

    //the salt of a new password, random bytes
    public function new_salt(): string
    {
        return bin2hex(random_bytes(8));
    }

    /**
     * a new session id, after a login or a logout
     */
    public function new_session(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE || headers_sent()) {
            return;
        }

        session_regenerate_id(true);
    }

    //get username by id
    public function usernamebyid(int $user_id): string|false
    {
        $return_now = $auth_status = false;

        extract(runHook('auth_func_usr_class', get_defined_vars()));

        if ($return_now) {
            return $auth_status;
        }

        //normal system
        $u = $this->get_data('name', $user_id);

        return $u['name'] ?? false;
    }

    //now our table, normal user system
    public function normal(string $name, string $pass, int $expire, bool $hashed = false, bool $loginadm = false): bool
    {
        global $SQL, $dbprefix, $config, $userinfo;

        $this->mail_unverified = false;

        $userinfo = [
            'id' => 0,
            'group_id' => 2,
        ];

        $query = [
            'SELECT' => '*',
            'FROM' => "{$dbprefix}users",
            'LIMIT' => '1',
        ];

        //the login cookie gives the id and the password token of the user, it is compared below
        if ($hashed) {
            $query['WHERE'] = 'id = :id';
            $query['BIND'] = ['id' => intval($name)];
        } else {
            $query['WHERE'] = 'clean_name = :clean_name';
            $query['BIND'] = ['clean_name' => $this->cleanusername($name)];
        }

        extract(runHook('qr_select_usrdata_n_usr_class', get_defined_vars()));
        $result = $SQL->build($query);

        if ($SQL->num_rows($result)) {
            while ($row = $SQL->fetch_array($result)) {
                if (empty($row['password'])) {
                    //more security
                    return false;
                }

                $phppass = $hashed ? $pass : $pass . $row['password_salt'];

                //CHECK IF IT'S MD5 PASSWORD
                if (strlen($row['password']) === 32 && empty($row['password_salt']) && defined('CONVERTED_SCRIPT')) {
                    $passmd5 = md5($pass);

                    ////update old md5 hash to phpass hash
                    if ($row['password'] === $passmd5) {
                        ////new salt
                        $new_salt = $this->new_salt();
                        ////new password hash
                        $new_password = $this->kleeja_hash_password(trim($pass) . $new_salt);

                        extract(runHook('qr_update_usrdata_md5_n_usr_class', get_defined_vars()));

                        ////update now !!
                        $update_query = [
                            'UPDATE' => "{$dbprefix}users",
                            'SET' => 'password = :password, password_salt = :salt',
                            'WHERE' => 'id = :id',
                            'BIND' => ['password' => $new_password, 'salt' => $new_salt, 'id' => intval($row['id'])],
                        ];

                        $SQL->build($update_query);
                    } else {
                        //if the password is wrong
                        return false;
                    }
                }

                //the admin panel login confirms the password of the user who is logged in
                if ($loginadm && (int) $row['id'] !== (int) $this->id()) {
                    return false;
                }

                if (
                    ($hashed && !hash_equals($this->password_token((string) $row['password']), $pass)) ||
                    ($this->kleeja_hash_password($phppass, $row['password']) !== true && $hashed === false)
                ) {
                    return false;
                }

                //a login waits for the link of the verification mail, it empties verification_hash, see ucp.php?verify_email=
                //the cookie of a user who is logged in, and the password of the admin panel, are not a new login,
                //so a user who changed the email stays logged in until the next login
                if (
                    !$hashed &&
                    !$loginadm &&
                    (int) ($config['verify_email'] ?? 0) === 1 &&
                    !empty($row['verification_hash'])
                ) {
                    $this->mail_unverified = true;

                    return false;
                }

                //the admin panel login checks the password only, the user is the same
                if (!$loginadm) {
                    $this->set_current_user($row);
                }

                //all user fileds info
                $userinfo = $row;

                if (!$hashed && !$loginadm) {
                    $this->set_login_cookie(
                        ['password' => $this->password_token((string) $row['password'])] + $row,
                        $expire,
                    );
                }

                //if last visit > 1 minute then update it
                if (empty($row['last_visit']) || time() - $row['last_visit'] > 60) {
                    $update_last_visit = [
                        'UPDATE' => "{$dbprefix}users",
                        'SET' => 'last_visit = :time',
                        'WHERE' => 'id = :id',
                        'BIND' => ['time' => time(), 'id' => intval($row['id'])],
                    ];

                    $SQL->build($update_last_visit);
                }

                extract(runHook('qr_while_usrdata_n_usr_class', get_defined_vars()));
            }
            $SQL->freeresult($result);

            unset($pass);

            return true;
        } else {
            return false;
        }
    }

    //whether the last login failed only because the email of the user is not verified yet
    public function mail_unverified(): bool
    {
        return $this->mail_unverified;
    }

    /**
     * the login cookie: id|password|expire|signature, every visit gives the id and the password to data() with $hashed,
     * which checks them with the database, see kleeja_check_user()
     * @param array $row    the id, and the password: password_token() of the hash of a user of Kleeja,
     *                      or the token of a plugin of another user system, that its data_func_usr_class hook checks
     * @param int   $expire when the cookie expires
     */
    public function set_login_cookie(array $row, int $expire): void
    {
        $id = (string) $row['id'];
        $password = (string) $row['password'];

        cookie()->set(
            'ulogu',
            $this->encode_login_cookie(
                $id . '|' . $password . '|' . $expire . '|' . $this->ulogu_signature($id, $password, (string) $expire),
            ),
            $expire,
        );
    }

    /**
     * what the login cookie of a user of Kleeja carries in place of the hash of the password: a keyed hash of it,
     * so a new password ends the logins of the other browsers
     */
    public function password_token(#[\SensitiveParameter] string $password_hash): string
    {
        return hash_hmac('sha256', 'login|' . $password_hash, $this->secret_key());
    }

    /**
     * the id, the password and the expire time of the login cookie of this request, after its signature is checked
     * @return array{id: string, password: string, expire: int}|false
     */
    public function login_cookie(): array|false
    {
        $cookie = cookie()->get('ulogu');

        if ($cookie === false || $cookie === '') {
            return false;
        }

        $parts = explode('|', $this->decode_login_cookie($cookie));

        if (count($parts) !== 4) {
            return false;
        }

        [$id, $password, $expire, $signature] = $parts;

        //constant-time check of the signature, and the cookie is not expired
        if (!hash_equals($this->ulogu_signature($id, $password, $expire), $signature) || (int) $expire <= time()) {
            return false;
        }

        return ['id' => $id, 'password' => $password, 'expire' => (int) $expire];
    }

    /**
     * make the login cookie of this browser again with the password token of the current user,
     * after a new password, which ended the logins of every browser
     */
    public function refresh_login_cookie(): void
    {
        $cookie = $this->login_cookie();

        if ($cookie !== false && ($row = $this->get_data('id, password'))) {
            $this->set_login_cookie(
                ['id' => $row['id'], 'password' => $this->password_token((string) $row['password'])],
                $cookie['expire'],
            );
        }
    }

    //base64 that the cookie and the URL keep as it is
    private function encode_login_cookie(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function decode_login_cookie(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/'), true);
    }

    //the secret of this site, h_key, made in includes/common.php
    private function secret_key(): string
    {
        global $config;

        //never empty, a random one for this request only, no cookie is good with it
        if (empty($config['h_key'])) {
            $config['h_key'] = bin2hex(random_bytes(20));
        }

        return (string) $config['h_key'];
    }

    /*
        get user data
        new function:1rc5+
    */
    public function get_data(string $type = '*', int $user_id = 0): array|false
    {
        global $dbprefix, $SQL;

        if (!$user_id) {
            $user_id = $this->id();
        }

        //todo :
        //if type != '*' and contains no , and type in 'name, id, email' return $this->id .. etc

        //te get files and update them !!
        $query_name = [
            'SELECT' => $type,
            'FROM' => "{$dbprefix}users",
            'WHERE' => 'id = :id',
            'BIND' => ['id' => intval($user_id)],
        ];

        extract(runHook('qr_select_userdata_in_usrclass', get_defined_vars()));
        $data_user = $SQL->fetch_array($SQL->build($query_name));

        return $data_user;
    }

    // user ids, kept as the database gave it (a string with MySQL, an int with SQLite), plugins compare it with ===
    public function id(): int|string|false
    {
        extract(runHook('id_func_usr_class', get_defined_vars()));

        return $this->current_user['id'] ?? (defined('USER_ID') ? USER_ID : false);
    }

    // group ids, kept as the database gave it, same as id()
    public function group_id(): int|string|false
    {
        extract(runHook('group_id_func_usr_class', get_defined_vars()));

        return $this->current_user['group_id'] ?? (defined('GROUP_ID') ? GROUP_ID : false);
    }

    // user name
    public function name(): string|false
    {
        extract(runHook('name_func_usr_class', get_defined_vars()));

        return $this->current_user['name'] ?? (defined('USER_NAME') ? USER_NAME : false);
    }

    // user mail
    public function mail(): string|false
    {
        extract(runHook('mail_func_usr_class', get_defined_vars()));

        return $this->current_user['mail'] ?? (defined('USER_MAIL') ? USER_MAIL : false);
    }

    // logout func
    public function logout(): bool
    {
        extract(runHook('logout_func_usr_class', get_defined_vars()));

        //acp
        if (user_can('enter_acp') && !empty($_SESSION['ADMINLOGIN'])) {
            $this->logout_cp();
        }

        //is ther any cookies
        cookie()->set('ulogu', '', time() - 31536000); //31536000 = year

        $this->new_session();

        return true;
    }

    // logut just from acp
    public function logout_cp(): bool
    {
        extract(runHook('logout_cp_func_usr_class', get_defined_vars()));

        if (!empty($_SESSION['ADMINLOGIN'])) {
            unset($_SESSION['ADMINLOGIN'], $_SESSION['USER_SESS'] /*, $_SESSION['LAST_VISIT']*/);
        }

        return true;
    }

    //clean usernames
    public function cleanusername(string $uname): string
    {
        extract(runHook('cleanusername_func_usr_class', get_defined_vars()));

        static $arabic_t = [];
        static $latin_t = [
            [
                'á',
                'à',
                'â',
                'ã',
                'å',
                'Á',
                'À',
                'Â',
                'Ã',
                'Å',
                'é',
                'è',
                'ê',
                'ë',
                'É',
                'È',
                'Ê',
                'í',
                'ì',
                'ï',
                'î',
                'Í',
                'Ì',
                'Î',
                'Ï',
                'ò',
                'ó',
                'ô',
                'õ',
                'º',
                'ø',
                'Ó',
                'Ò',
                'Ô',
                'Õ',
                'Ø',
                'ú',
                'ù',
                'û',
                'Ú',
                'Ù',
                'Û',
                'ç',
                'Ç',
                'Ñ',
                'ñ',
                'ÿ',
                'Ë',
            ],
            [
                'a',
                'a',
                'a',
                'a',
                'a',
                'a',
                'a',
                'a',
                'a',
                'a',
                'e',
                'e',
                'e',
                'e',
                'e',
                'e',
                'e',
                'i',
                'i',
                'i',
                'i',
                'i',
                'i',
                'i',
                'i',
                'o',
                'o',
                'o',
                'o',
                'o',
                'o',
                'o',
                'o',
                'o',
                'o',
                'o',
                'u',
                'u',
                'u',
                'u',
                'u',
                'u',
                'c',
                'c',
                'n',
                'n',
                'y',
                'e',
            ],
        ];

        if (empty($arabic_t)) {
            //Arabic chars must be stay in utf8 format, so we encoded them
            $arabic_t = unserialize(
                base64_decode(
                    'YToyOntpOjA7YToxMjp7aTowO3M6Mjoi2KMiO2k6MTtzOjI6ItilIjtpOjI7czoyOiLYpCI7aTozO3M6Mjoi2YAiO2k6NDtzOjI6Itm' .
                        'LIjtpOjU7czoyOiLZjCI7aTo2O3M6Mjoi2Y8iO2k6NztzOjI6ItmOIjtpOjg7czoyOiLZkCI7aTo5O3M6Mjoi2ZIiO2k6MTA7czoyOiLYoiI7aToxMTtzOjI6ItimIjt9aToxO' .
                        '2E6MTI6e2k6MDtzOjI6ItinIjtpOjE7czoyOiLYpyI7aToyO3M6Mjoi2YgiO2k6MztzOjA6IiI7aTo0O3M6MDoiIjtpOjU7czowOiIiO2k6NjtzOjA6IiI7aTo3O3M6MDoiIjt' .
                        'pOjg7czowOiIiO2k6OTtzOjA6IiI7aToxMDtzOjI6ItinIjtpOjExO3M6Mjoi2YkiO319',
                ),
                ['allowed_classes' => false],
            );
        }

        $uname = str_replace($latin_t[0], $latin_t[1], $uname); //replace confusable Latin chars
        $uname = str_replace($arabic_t[0], $arabic_t[1], $uname); //replace confusable Arabic chars
        $uname = preg_replace('#(?:[\x00-\x1F\x7F]+|(?:\xC2[\x80-\x9F])+)#', '', $uname); //un-wanted utf8 control chars
        $uname = preg_replace('# {2,}#', ' ', $uname); //2+ spaces with one space

        return strtolower($uname);
    }

    //depand on phpass class
    //return the hash of $password, or when $check_pass is given, whether $password matches it
    public function kleeja_hash_password(string $password, string $check_pass = ''): string|bool
    {
        include_once 'phpass.php';

        extract(runHook('kleeja_hash_password_func_usr_class', get_defined_vars()));

        $hasher = new PasswordHash(8, true);
        $return = $hasher->HashPassword($password);

        //return check or hash
        return $check_pass !== '' ? $hasher->CheckPassword($password, $check_pass) : $return;
    }

    //kleeja cookie
    public function kleeja_set_cookie(string $name, string $value, int $expire): void
    {
        // for plugins that are still using the old version of kleeja
        cookie()->set($name, $value, $expire);
    }

    //keyed signature (HMAC) over the login cookie: id, password and expire time,
    //none of them can be changed without the secret key of the site
    public function ulogu_signature(string $id, #[\SensitiveParameter] string $password, string $expire): string
    {
        return hash_hmac('sha256', $id . '|' . $password . '|' . $expire, $this->secret_key());
    }

    //kept for the plugins of older versions only. It is not an encryption, so never use it for anything secret,
    //the login cookie doesn't use it
    public function en_de_crypt(string $data, int $type = 1): string
    {
        static $txt = [];

        if (empty($txt)) {
            $chars = str_split($this->secret_key());

            foreach (range('a', 'z') as $k => $v) {
                if (!isset($chars[$k])) {
                    break;
                }
                $txt[$v] = $chars[$k] . $k . '-';
            }
        }

        switch ($type) {
            case 1:
                $data = str_replace('=', '_', base64_encode($data));
                $data = strtr($data, $txt);

                break;

            case 2:
                $txtx = array_flip($txt);
                $txtx = array_reverse($txtx, true);
                $data = strtr($data, $txtx);
                $data = base64_decode(str_replace('_', '=', $data));

                break;
        }

        return $data;
    }

    //
    //get cookie
    //
    public function kleeja_get_cookie(string $name): string|false
    {
        // for plugins that are still using old version of kleeja
        return cookie()->get($name);
    }

    //check if user is admin or not
    //return : mean return true or false, but if return is false will show msg
    public function kleeja_check_user(): bool
    {
        global $config, $userinfo;

        extract(runHook('kleeja_check_user_func_usr_class', get_defined_vars()));

        //to make sure
        $userinfo = [
            'id' => -1,
            'group_id' => 2,
        ];

        //if login up
        if (cookie()->get('ulogu')) {
            $user_data = false;

            //every visit checks the user with the database: a deleted user, a new password
            //or another group take effect at once, not when the cookie expires
            if (($cookie = $this->login_cookie()) !== false) {
                $user_data = $this->data(
                    $cookie['id'],
                    $cookie['password'],
                    hashed: true,
                    expire: $cookie['expire'] - time(),
                );
            }

            if ($user_data !== false) {
                return $user_data;
            }

            $this->logout();

            //the cookie is no good anymore, the rest of this visit is a guest's
            $userinfo = [
                'id' => -1,
                'group_id' => 2,
            ];
        }

        //guest
        $this->set_current_user($userinfo);

        return false; //nothing
    }

    /**
     * keep the user of this request, and define the constants that are not defined yet,
     * they stay for the plugins that read them
     * @param array $user a row of the users table, or the id and the group of a guest
     */
    private function set_current_user(array $user): void
    {
        $constants = [
            'id' => 'USER_ID',
            'group_id' => 'GROUP_ID',
            'name' => 'USER_NAME',
            'mail' => 'USER_MAIL',
            'last_visit' => 'LAST_VISIT',
        ];

        $this->current_user = array_intersect_key($user, $constants);

        foreach ($this->current_user as $key => $value) {
            if (!defined($constants[$key])) {
                define($constants[$key], $value);
            }
        }
    }
}
