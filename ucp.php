<?php
/**
 *
 * @package Kleeja
 * @copyright (c) 2007 Kleeja.net
 * @license ./docs/license.txt
 *
 */

/**
 * @ignore
 */
define('IN_KLEEJA', true);
define('IN_UCP', true);

require_once 'includes/common.php';

extract(runHook('begin_usrcp_page', get_defined_vars()));

$extra = '';
$show_style = true;
$styleePath = '';

//the link of the verification mail is ucp.php?verify_email=hash, without a go
switch (ig('verify_email') ? 'verify_email' : g('go')) {
    //
    //login page
    //
    case 'login':
        //page info
        $stylee = 'login';
        $titlee = $lang['LOGIN'];
        $action = 'ucp.php?go=login' . (ig('return') ? '&amp;return=' . g('return') : '');
        $forget_pass_link = 'ucp.php?go=get_pass';
        $H_FORM_KEYS = kleeja_add_form_key('login');
        //no error yet
        $ERRORS = false;

        //_post
        $t_lname = p('lname');
        $t_lpass = p('lpass');

        extract(runHook('login_before_submit', get_defined_vars()));

        //logon before !
        if ($usrcp->name()) {
            extract(runHook('login_logon_before', get_defined_vars()));

            $errorpage = true;
            $text =
                $lang['LOGINED_BEFORE'] .
                ' ..<br /> <a href="' .
                $config['siteurl'] .
                ($config['mod_writer'] ? 'logout.html' : 'ucp.php?go=logout') .
                '">' .
                $lang['LOGOUT'] .
                '</a>';
            kleeja_info($text);
        } elseif (ip('submit')) {
            $ERRORS = [];

            extract(runHook('login_after_submit', get_defined_vars()));

            //check for form key
            if (!kleeja_check_form_key('login')) {
                $ERRORS['form_key'] = $lang['INVALID_FORM_KEY'];
            }

            if (!kleeja_check_captcha()) {
                if (function_exists('gd_info')) {
                    $ERRORS['captcha'] = $lang['WRONG_VERTY_CODE'];
                }
            }

            if (empty(p('lname')) || empty(p('lpass'))) {
                $ERRORS['empty_fields'] = $lang['EMPTY_FIELDS'];
            }

            extract(runHook('login_after_submit2', get_defined_vars()));

            if (empty($ERRORS)) {
                //the seconds of "remember me", data() keeps them under usrcp::MAX_LOGIN_SECONDS
                if (!$usrcp->data(p('lname'), p('lpass'), expire: ip('remme') ? p('remme', 'int') : 0)) {
                    $ERRORS['login_check'] = $usrcp->mail_unverified()
                        ? $lang['LOGIN_MAIL_NOT_VERIFIED']
                        : $lang['LOGIN_ERROR'];
                } else {
                    $errorpage = true;
                    extract(runHook('login_data_no_error', get_defined_vars()));

                    if (ig('return')) {
                        redirect(kleeja_login_return_url(g('return')));
                        $SQL->close();

                        exit();
                    }

                    $text =
                        $lang['LOGIN_SUCCESFUL'] .
                        ' <br /> <a href="' .
                        $config['siteurl'] .
                        '">' .
                        $lang['HOME'] .
                        '</a>';
                    kleeja_info($text, redirect: $config['siteurl'], rs: 1);
                }
            }
        }

        break;

    //
    //register page
    //
    case 'register':
        //page info
        $stylee = 'register';
        $titlee = $lang['REGISTER'];
        $action = 'ucp.php?go=register';
        $H_FORM_KEYS = kleeja_add_form_key('register');
        //no error yet
        $ERRORS = false;

        //config register
        if ((int) $config['register'] !== 1 && (int) $config['user_system'] === 1) {
            kleeja_info($lang['REGISTER_CLOSED'], $lang['PLACE_NO_YOU']);
        } elseif ((int) $config['user_system'] !== 1) {
            $goto_forum_link = '...';
            extract(runHook('register_not_default_sys', get_defined_vars()));

            kleeja_info(
                '<a href="' .
                    $goto_forum_link .
                    '" title="' .
                    $lang['REGISTER'] .
                    '" target="_blank">' .
                    $lang['REGISTER'] .
                    '</a>',
                $lang['REGISTER'],
            );
        }

        //logon before !
        if ($usrcp->name()) {
            extract(runHook('register_logon_before', get_defined_vars()));
            kleeja_info($lang['REGISTERED_BEFORE']);
        }

        //_post
        $t_lname = p('lname');
        $t_lpass = p('lpass');
        $t_lpass2 = p('lpass2');
        $t_lmail = p('lmail');

        //no submit
        if (!ip('submit')) {
            extract(runHook('register_no_submit', get_defined_vars()));
        } else {
            // submit
            $ERRORS = [];

            extract(runHook('register_submit', get_defined_vars()));

            //check for form key
            if (!kleeja_check_form_key('register')) {
                $ERRORS['form_key'] = $lang['INVALID_FORM_KEY'];
            }

            if (!kleeja_check_captcha()) {
                $ERRORS['captcha'] = $lang['WRONG_VERTY_CODE'];
            }

            if (trim(p('lname')) === '' || trim(p('lpass')) === '' || trim(p('lmail')) === '') {
                $ERRORS['empty_fields'] = $lang['EMPTY_FIELDS'];
            }

            if ($t_lpass !== $t_lpass2) {
                $ERRORS['pass_neq_pass2'] = $lang['PASS_NEQ_PASS2'];
            }

            if (
                !preg_match(
                    "/^[_a-z0-9-]+(\.[_a-z0-9-]+)*@[a-z0-9-]+(\.[a-z0-9-]+)*(\.[a-z]{2,4})$/i",
                    trim(p('lmail')),
                )
            ) {
                $ERRORS['lmail'] = $lang['WRONG_EMAIL'];
            }

            if (
                strlen(trim(p('lname'))) < 3 ||
                strlen(trim(p('lname'))) > 50 ||
                preg_match('/[^\p{L}_-]/u', p('lname'))
            ) {
                $ERRORS['lname'] = $lang['WRONG_NAME'];
            } elseif (
                $SQL->num_rows(
                    $SQL->query("SELECT * FROM {$dbprefix}users WHERE clean_name = :clean_name", [
                        'clean_name' => trim(kleeja_html_encode($usrcp->cleanusername(p('lname')))),
                    ]),
                ) !== 0
            ) {
                $ERRORS['name_exists_before'] = $lang['EXIST_NAME'];
            } elseif (
                $SQL->num_rows(
                    $SQL->query("SELECT * FROM {$dbprefix}users WHERE mail = :mail", [
                        'mail' => strtolower(trim(kleeja_html_encode(p('lmail')))),
                    ]),
                ) !== 0
            ) {
                $ERRORS['mail_exists_before'] = $lang['EXIST_EMAIL'];
            }

            extract(runHook('register_submit2', get_defined_vars()));

            //no errors, lets do process
            if (empty($ERRORS)) {
                $name = kleeja_html_encode(trim(p('lname')));
                $user_salt = $usrcp->new_salt();
                //hash the same password text that the login checks
                $pass = (string) $usrcp->kleeja_hash_password(trim(p('lpass')) . $user_salt);
                $mail = strtolower(trim(kleeja_html_encode(p('lmail'))));
                $clean_name = (string) $usrcp->cleanusername($name);
                //the user can log in after the link of the verification mail empties it, see verify_email below
                $verification_hash = (int) ($config['verify_email'] ?? 0) === 1 ? bin2hex(random_bytes(32)) : null;

                $insert_query = [
                    'INSERT' => 'name ,password, password_salt ,mail, register_time, clean_name, group_id',
                    'INTO' => "{$dbprefix}users",
                    'VALUES' => ':name, :password, :salt, :mail, :time, :clean_name, :group_id',
                    'BIND' => [
                        'name' => $name,
                        'password' => $pass,
                        'salt' => $user_salt,
                        'mail' => $mail,
                        'time' => time(),
                        'clean_name' => $clean_name,
                        'group_id' => $config['default_group'],
                    ],
                ];

                //the column comes with the setting in the same database update, so it isn't there before it
                if ($verification_hash !== null) {
                    $insert_query['INSERT'] .= ', verification_hash';
                    $insert_query['VALUES'] .= ', :verification_hash';
                    $insert_query['BIND']['verification_hash'] = $verification_hash;
                }

                extract(runHook('qr_insert_new_user_register', get_defined_vars()));

                if ($SQL->build($insert_query)) {
                    $last_user_id = $SQL->insert_id();
                    $text =
                        $lang['REGISTER_SUCCESFUL'] .
                        ' <br /> <a href="' .
                        $config['siteurl'] .
                        '">' .
                        $lang['HOME'] .
                        '</a>';

                    //update number of stats
                    $update_query = [
                        'UPDATE' => "{$dbprefix}stats",
                        'SET' => 'users = users + 1, lastuser = :name',
                        'BIND' => ['name' => $name],
                    ];

                    extract(runHook('ok_added_users_register', get_defined_vars()));

                    if ($SQL->build($update_query)) {
                        //delete cache ..
                        delete_cache('data_stats');
                    }

                    //no login before the email is verified, the mail has the link of verify_email below
                    if ($verification_hash !== null) {
                        $sent = kleeja_send_verification_mail(
                            $mail,
                            $name,
                            $verification_hash,
                            sprintf($lang['MAIL_VERIFY_EMAIL_INTRO'], $config['sitename']),
                            $lang['MAIL_VERIFY_EMAIL_IGNORE'],
                        );

                        if (!$sent) {
                            kleeja_err($lang['CANT_SEND_VERIFY_EMAIL'], $lang['REGISTER']);
                        }

                        kleeja_info($lang['REGISTER_VERIFY_EMAIL'], $lang['REGISTER']);
                    }

                    //auto login
                    $usrcp->data($t_lname, $t_lpass, expire: false);
                    kleeja_info($text, redirect: $config['siteurl'], rs: 3);
                }
            }
        }

        break;

    //
    //the link of the verification mail, see register
    //
    case 'verify_email':
        extract(runHook('begin_verify_email', get_defined_vars()));

        //bin2hex(random_bytes(32)) of register, anything else is not a link of ours
        $verification_hash = g('verify_email');

        if (!preg_match('/^[a-f0-9]{64}$/', $verification_hash)) {
            kleeja_err($lang['VERIFY_EMAIL_WRONG_LINK']);
        }

        $result = $SQL->query("SELECT id FROM {$dbprefix}users WHERE verification_hash = :hash", [
            'hash' => $verification_hash,
        ]);

        //a used link matches nobody, the hash is emptied below
        if (!$SQL->num_rows($result)) {
            kleeja_err($lang['VERIFY_EMAIL_WRONG_LINK']);
        }

        $row = $SQL->fetch_array($result);
        $SQL->freeresult($result);

        $update_query = [
            'UPDATE' => "{$dbprefix}users",
            'SET' => 'verification_hash = NULL',
            'WHERE' => 'id = :id',
            'BIND' => ['id' => (int) $row['id']],
        ];

        extract(runHook('qr_update_verify_email', get_defined_vars()));

        $SQL->build($update_query);

        $text =
            $lang['VERIFY_EMAIL_DONE'] .
            '<br /><a href="' .
            $config['siteurl'] .
            ($config['mod_writer'] ? 'login.html' : 'ucp.php?go=login') .
            '">' .
            $lang['LOGIN'] .
            '</a>';
        kleeja_info($text);

        break;

    //
    //logout action
    //
    case 'logout':
        extract(runHook('begin_logout', get_defined_vars()));

        if ($usrcp->logout()) {
            $text = $lang['LOGOUT_SUCCESFUL'] . '<br /> <a href="' . $config['siteurl'] . '">' . $lang['HOME'] . '</a>';
            kleeja_info($text, $lang['LOGOUT'], redirect: $config['siteurl'], rs: 1);
        } else {
            kleeja_err($lang['LOGOUT_ERROR']);
        }

        extract(runHook('end_logout', get_defined_vars()));

        break;

    //
    //files user page
    //
    case 'fileuser':
        extract(runHook('begin_fileuser', get_defined_vars()));

        $stylee = 'fileuser';
        $H_FORM_KEYS = kleeja_add_form_key('fileuser');

        $user_id_get = ig('id') ? g('id', 'int') : false;
        $user_id = !$user_id_get && $usrcp->id() ? $usrcp->id() : $user_id_get;
        $user_himself = (int) $usrcp->id() === (int) $user_id;
        $action = $config['siteurl'] . 'ucp.php?go=fileuser' . (ig('page') ? '&amp;page=' . g('page', 'int') : '');

        //no logon before
        if (!$usrcp->name() && !ig('id')) {
            kleeja_err($lang['USER_PLACE'], $lang['PLACE_NO_YOU'], redirect: 'index.php');
        }

        //Not allowed to browse files's folders of other users
        if (!user_can('access_fileusers') && !$user_himself) {
            extract(runHook('user_cannot_access_fileusers', get_defined_vars()));
            kleeja_info($lang['HV_NOT_PRVLG_ACCESS'], $lang['HV_NOT_PRVLG_ACCESS']);
        }

        //Not allowed to access this page ?
        if (!user_can('access_fileuser') && $user_himself) {
            extract(runHook('user_cannot_access_fileuser', get_defined_vars()));
            kleeja_info($lang['HV_NOT_PRVLG_ACCESS'], $lang['HV_NOT_PRVLG_ACCESS']);
        }

        //fileuser is closed ?
        if ((int) $config['enable_userfile'] !== 1 && !user_can('enter_acp')) {
            kleeja_info($lang['USERFILE_CLOSED'], $lang['CLOSED_FEATURE']);
        }

        //get user options and name
        $data_user =
            (int) $config['user_system'] === 1
                ? $usrcp->get_data('name, show_my_filecp', $user_id)
                : ['name' => $usrcp->usernamebyid($user_id), 'show_my_filecp' => '1'];

        //if there is no username, then there is no user at all
        if (empty($data_user['name'])) {
            kleeja_err($lang['NOT_EXSIT_USER'], $lang['PLACE_NO_YOU']);
        }

        //this user closed his folder, and it's not the current user folder
        if (!$data_user['show_my_filecp'] && (int) $usrcp->id() !== (int) $user_id && !user_can('enter_acp')) {
            kleeja_info($lang['USERFILE_CLOSED'], $lang['CLOSED_FEATURE']);
        }

        $query = [
            'SELECT' => 'f.id, f.name, f.real_filename, f.folder, f.type, f.uploads, f.time, f.size',
            'FROM' => "{$dbprefix}files f",
            'WHERE' => 'f.user = :user',
            'BIND' => ['user' => $user_id],
            'ORDER BY' => 'f.id DESC',
        ];

        //pager
        $perpage = 16;
        $result_p = $SQL->build($query);
        $nums_rows = $SQL->num_rows($result_p);
        $currentPage = ig('page') ? g('page', 'int') : 1;
        $Pager = new Pagination($perpage, $nums_rows, $currentPage);
        $start = $Pager->getStartRow();

        $your_fileuser =
            $config['siteurl'] .
            ($config['mod_writer']
                ? 'fileuser-' . $usrcp->id() . '.html'
                : 'ucp.php?go=fileuser&amp;id=' . $usrcp->id());
        $total_pages = $Pager->getTotalPages();
        $linkgoto =
            $config['siteurl'] .
            ($config['mod_writer']
                ? 'fileuser-' .
                    $user_id .
                    ($currentPage > 1 && $currentPage <= $total_pages ? '-' . $currentPage : '') .
                    '.html'
                : 'ucp.php?go=fileuser' .
                    (ig('id') ? (g('id', 'int') === (int) $usrcp->id() ? '' : '&amp;id=' . g('id')) : null));

        $page_nums = $Pager->print_nums(str_replace('.html', '', $linkgoto));

        $no_results = true;

        if ((int) $config['user_system'] !== 1 && (int) $usrcp->id() !== (int) $user_id) {
            $data_user['name'] = $usrcp->usernamebyid($user_id);
        }

        $user_name = !$data_user['name'] ? false : kleeja_html_display($data_user['name']);

        //set page title
        $titlee = $lang['FILEUSER'] . ': ' . $user_name;

        //there is result ? show them
        if ($nums_rows !== 0) {
            $no_results = false;

            if (!ip('submit_all_files')) {
                // in delete all files we do not need any limit;
                $query['LIMIT'] = ':start, :perpage';
                $query['BIND'] += ['start' => $start, 'perpage' => $perpage];
            }

            extract(runHook('qr_select_files_in_fileuser', get_defined_vars()));

            $result = $SQL->build($query);

            $i = $currentPage * $perpage - $perpage;
            $tdnumi = $num = $files_num = $imgs_num = $sizes = 0;
            while ($row = $SQL->fetch_array($result)) {
                ++$i;
                $file_info = [
                    '::ID::' => $row['id'],
                    '::NAME::' => $row['name'],
                    '::DIR::' => $row['folder'],
                    '::FNAME::' => $row['real_filename'],
                ];

                $is_image = in_array(strtolower(trim($row['type'])), ['gif', 'jpg', 'jpeg', 'bmp', 'png'])
                    ? true
                    : false;

                $url = $is_image ? kleeja_get_link('image', $file_info) : kleeja_get_link('file', $file_info);

                $url_thumb = kleeja_get_link('thumb', $file_info);

                $url_fileuser = $is_image
                    ? $url
                    : (file_exists('images/filetypes/' . $row['type'] . '.png')
                        ? 'images/filetypes/' . $row['type'] . '.png'
                        : 'images/filetypes/file.png');

                $file_name = $row['real_filename'] === '' ? $row['name'] : $row['real_filename'];

                //make new lovely arrays !!
                $arr[] = [
                    'id' => $row['id'],
                    //decoded before it is cut, so an entity like &quot; is not cut in half
                    'name_file' => kleeja_html_encode(shorten_text(kleeja_html_decode($file_name), 25)),
                    'file_type' => $row['type'],
                    'uploads' => $row['uploads'],
                    'tdnum' => $tdnumi === 0 ? '<ul>' : '',
                    'tdnum2' => $tdnumi === 4 ? '</ul>' : '',
                    'href' => $url,
                    'size' => readable_size($row['size']),
                    'time' => !empty($row['time']) ? kleeja_date($row['time']) : '...',
                    'thumb_link' => $is_image ? $url_thumb : $url_fileuser,
                    'is_image' => $is_image,
                ];

                $tdnumi = $tdnumi === 2 ? 0 : $tdnumi + 1;

                if (ip('submit_files') && $user_himself) {
                    extract(runHook('submit_in_fileuser', get_defined_vars()));

                    //check for form key
                    if (!kleeja_check_form_key('fileuser', 1800 /* half hour */)) {
                        kleeja_info($lang['INVALID_FORM_KEY']);
                    }

                    if (ip('del_' . $row['id'])) {
                        //delete from folder ..
                        @kleeja_unlink($row['folder'] . '/' . $row['name']);

                        //delete thumb
                        if (file_exists($row['folder'] . '/thumbs/' . $row['name'])) {
                            @kleeja_unlink($row['folder'] . '/thumbs/' . $row['name']);
                        }

                        $ids[] = $row['id'];

                        if ($is_image) {
                            $imgs_num++;
                        } else {
                            $files_num++;
                        }

                        $sizes += $row['size'];
                    }
                }

                if (ip('submit_all_files') && $user_himself) {
                    extract(runHook('submit_in_all_fileuser', get_defined_vars()));

                    //check for form key
                    if (!kleeja_check_form_key('fileuser', 1800 /* half hour */)) {
                        kleeja_info($lang['INVALID_FORM_KEY']);
                    }

                    //delete all files
                    @kleeja_unlink($row['folder'] . '/' . $row['name']);

                    //delete thumb
                    if (file_exists($row['folder'] . '/thumbs/' . $row['name'])) {
                        @kleeja_unlink($row['folder'] . '/thumbs/' . $row['name']);
                    }

                    $ids[] = $row['id'];

                    if ($is_image) {
                        $imgs_num++;
                    } else {
                        $files_num++;
                    }

                    $sizes += $row['size'];
                }
            }

            $SQL->freeresult($result_p);
            $SQL->freeresult($result);

            //
            //after submit
            //
            if (ip('submit_files') && $user_himself) {
                //no files to delete
                if (isset($ids) && !empty($ids)) {
                    $query_del = [
                        'DELETE' => "{$dbprefix}files",
                        'WHERE' => 'id IN (:ids)',
                        'BIND' => ['ids' => $ids],
                    ];

                    extract(runHook('qr_del_files_in_filecp', get_defined_vars()));
                    $SQL->build($query_del);

                    if ($files_num <= $stat_files && $imgs_num <= $stat_imgs) {
                        //update number of stats
                        $update_query = [
                            'UPDATE' => "{$dbprefix}stats",
                            'SET' => 'sizes = sizes - :sizes, files = files - :files, imgs = imgs - :imgs',
                            'BIND' => ['sizes' => $sizes, 'files' => $files_num, 'imgs' => $imgs_num],
                        ];

                        $SQL->build($update_query);
                    }

                    //delete is ok, show msg
                    kleeja_info($lang['FILES_DELETED'], redirect: $linkgoto, rs: 2);
                } else {
                    //no file selected, show msg
                    kleeja_info($lang['NO_FILE_SELECTED'], redirect: $linkgoto, rs: 2);
                }
            }

            if (ip('submit_all_files') && $user_himself) {
                if (isset($ids) && !empty($ids)) {
                    $query_del = [
                        'DELETE' => "{$dbprefix}files",
                        'WHERE' => 'id IN (:ids)',
                        'BIND' => ['ids' => $ids],
                    ];

                    extract(runHook('qr_del_files_in_filecp', get_defined_vars()));
                    $SQL->build($query_del);

                    if ($files_num <= $stat_files && $imgs_num <= $stat_imgs) {
                        //update number of stats
                        $update_query = [
                            'UPDATE' => "{$dbprefix}stats",
                            'SET' => 'sizes = sizes - :sizes, files = files - :files, imgs = imgs - :imgs',
                            'BIND' => ['sizes' => $sizes, 'files' => $files_num, 'imgs' => $imgs_num],
                        ];

                        $SQL->build($update_query);
                    }

                    //write  all delete log for current user for last time only
                    $log_msg =
                        $usrcp->name() .
                        ' has deleted all his/her files at this time : ' .
                        date('H:i a, d-m-Y') .
                        "] \r\n" .
                        'files numbers:' .
                        $files_num .
                        "\r\n" .
                        'images numbers:' .
                        $imgs_num .
                        "\r\n";
                    $last_id = PATH . 'cache/' . $usrcp->id() . $usrcp->name(); //based on user id
                    file_put_contents($last_id, $log_msg);

                    //delete all files , show msg
                    kleeja_info($lang['ALL_DELETED'], redirect: $linkgoto, rs: 2);
                } else {
                    //no file selected, show msg
                    kleeja_info($lang['NO_FILES_DELETE'], redirect: $linkgoto, rs: 2);
                }
            }
        } //num result

        extract(runHook('end_fileuser', get_defined_vars()));

        break;

    case 'profile':
        //not a user
        if (!$usrcp->name()) {
            kleeja_info($lang['USER_PLACE'], $lang['PLACE_NO_YOU']);
        }

        $stylee = 'profile';
        $titlee = $lang['PROFILE'];
        $action = 'ucp.php?go=profile';
        $name = kleeja_html_display($usrcp->name());
        $mail = $usrcp->mail();
        extract($usrcp->get_data('show_my_filecp, password_salt'));
        $data_forum = (int) $config['user_system'] === 1;
        $link_avater = sprintf(
            $lang['EDIT_U_AVATER_LINK'],
            '<a target="_blank" href="https://www.gravatar.com/">',
            '</a>',
        );
        $H_FORM_KEYS = kleeja_add_form_key('profile');
        //no error yet
        $ERRORS = false;

        $goto_forum_link = '...';

        //_post
        $t_pppass_old = p('pppass_old');
        $t_ppass_old = p('ppass_old');
        $t_ppass_new = p('ppass_new');
        $t_ppass_new2 = p('ppass_new2');

        extract(runHook('no_submit_profile', get_defined_vars()));

        //
        // after submit
        //
        if (ip('submit_data')) {
            $ERRORS = [];

            extract(runHook('submit_profile', get_defined_vars()));

            //check for form key
            if (!kleeja_check_form_key('profile')) {
                $ERRORS['form_key'] = $lang['INVALID_FORM_KEY'];
            }

            //if there is new pass AND new pass1 = new pass2 AND old pass is exists & true
            if (!empty(p('ppass_new'))) {
                if (p('ppass_new') !== p('ppass_new2')) {
                    $ERRORS['pass1_neq_pass2'] = $lang['PASS_O_PASS2'];
                }
                //if current pass is not correct
                elseif (
                    empty(p('ppass_old')) ||
                    !$usrcp->kleeja_hash_password(p('ppass_old') . $password_salt, $userinfo['password'])
                ) {
                    $ERRORS['curnt_old_pass'] = $lang['CURRENT_PASS_WRONG'];
                }
            }

            //if email is not equal to current email AND email not exists before
            $new_mail = false;

            if ($usrcp->mail() !== trim(strtolower(p('pmail')))) {
                //if current pass is not correct
                if (
                    empty(p('pppass_old')) ||
                    !$usrcp->kleeja_hash_password(p('pppass_old') . $password_salt, $userinfo['password'])
                ) {
                    $ERRORS['curnt_old_pass'] = $lang['CURRENT_PASS_WRONG'];
                }
                //If email is not valid
                elseif (
                    !preg_match(
                        '/^[_a-z0-9-]+(\.[_a-z0-9-]+)*@[a-z0-9-]+(\.[a-z0-9-]+)*(\.[a-z]{2,4})$/i',
                        trim(p('pmail')),
                    ) ||
                    trim(p('pmail')) === ''
                ) {
                    $ERRORS['wrong_email'] = $lang['WRONG_EMAIL'];
                }
                //if email already exists
                elseif (
                    $SQL->num_rows(
                        $SQL->query("SELECT * FROM {$dbprefix}users WHERE mail = :mail", [
                            'mail' => strtolower(trim(kleeja_html_encode(p('pmail')))),
                        ]),
                    ) !== 0
                ) {
                    $ERRORS['mail_exists_before'] = $lang['EXIST_EMAIL'];
                } else {
                    $new_mail = true;
                }
            }

            extract(runHook('submit_profile2', get_defined_vars()));

            //a new email is verified before the next login. The mail goes first, so the email is not changed
            //to one that can't get the link, the user couldn't log in again
            $verification_hash = null;

            if (empty($ERRORS) && $new_mail && (int) ($config['verify_email'] ?? 0) === 1) {
                $verification_hash = bin2hex(random_bytes(32));

                $sent = kleeja_send_verification_mail(
                    strtolower(trim(p('pmail'))),
                    (string) $usrcp->name(),
                    $verification_hash,
                    sprintf($lang['MAIL_VERIFY_NEW_EMAIL_INTRO'], $config['sitename']),
                    $lang['MAIL_VERIFY_NEW_EMAIL_IGNORE'],
                );

                if (!$sent) {
                    $ERRORS['verify_mail'] = $lang['CANT_SEND_VERIFY_NEW_EMAIL'];
                }
            }

            //no errors , do it
            if (empty($ERRORS)) {
                $user_salt = $usrcp->new_salt();
                $mail = $new_mail
                    ? 'mail = :mail' . ($verification_hash !== null ? ', verification_hash = :verification_hash' : '')
                    : '';
                $showmyfile =
                    p('show_my_filecp', 'int') !== (int) $show_my_filecp
                        ? ($mail === '' ? '' : ', ') . 'show_my_filecp = :show_my_filecp'
                        : '';
                $pass = !empty(p('ppass_new'))
                    ? ($showmyfile !== '' || $mail !== '' ? ', ' : '') .
                        "password = :password, password_salt = :salt, hash_key = '', hash_key_expire = 0"
                    : '';
                $id = (int) $usrcp->id();

                $update_query = [
                    'UPDATE' => "{$dbprefix}users",
                    'SET' => $mail . $showmyfile . $pass,
                    'WHERE' => 'id = :id',
                    'BIND' => [
                        'mail' => kleeja_html_encode(strtolower(trim(p('pmail')))),
                        'verification_hash' => $verification_hash,
                        'show_my_filecp' => p('show_my_filecp', 'int'),
                        //hash the same password text that the login checks
                        'password' => $pass ? $usrcp->kleeja_hash_password(p('ppass_new') . $user_salt) : '',
                        'salt' => $user_salt,
                        'id' => $id,
                    ],
                ];

                extract(runHook('qr_update_data_in_profile', get_defined_vars()));

                if (trim($update_query['SET']) === '') {
                    $text = $lang['DATA_CHANGED_NO'];
                } else {
                    $text =
                        $lang['DATA_CHANGED_O_LO'] .
                        ($verification_hash !== null ? '<br />' . $lang['VERIFY_NEW_EMAIL_SENT'] : '');
                    $SQL->build($update_query);

                    //a new password ends the logins of every browser, this one stays logged in
                    if ($pass !== '') {
                        $usrcp->refresh_login_cookie();
                    }
                }

                kleeja_info($text, redirect: $action);
            }
        } //else submit

        extract(runHook('end_profile', get_defined_vars()));

        break;

    //
    //reset password page
    //
    case 'get_pass':
        //if not default system, let's give him a link for integrated script
        if ((int) $config['user_system'] !== 1) {
            $forgetpass_link = '...';
            extract(runHook('get_pass_resetpass_link', get_defined_vars()));

            $text = '<a href="' . $forgetpass_link . '">' . $lang['LOST_PASS_FORUM'] . '</a>';
            kleeja_info($text, $lang['PLACE_NO_YOU']);
        }

        //page info
        $stylee = 'get_pass';
        $titlee = $lang['GET_LOSTPASS'];
        $action = 'ucp.php?go=get_pass';
        $H_FORM_KEYS = kleeja_add_form_key('get_pass');
        //no error yet
        $ERRORS = false;

        //the link of the mail, ucp.php?go=get_pass&activation_key=...&uid=1, opens a form to choose a new password
        if (ig('activation_key') && ig('uid')) {
            extract(runHook('get_pass_activation_key', get_defined_vars()));

            //the key is in the address of this page, no Referer header carries it to other sites
            header('Referrer-Policy: no-referrer');

            $reset_key = preg_replace('![^a-f0-9]!', '', strtolower(g('activation_key')));
            $u_id = g('uid', 'int');

            $result = $SQL->query("SELECT hash_key, hash_key_expire FROM {$dbprefix}users WHERE id = :id", [
                'id' => $u_id,
            ]);
            $reset_row = $SQL->num_rows($result) ? $SQL->fetch_array($result) : false;
            $SQL->freeresult($result);

            //the database keeps a hash of the key, and the link works for usrcp::RESET_LINK_SECONDS once
            if (
                $reset_row === false ||
                $reset_key === '' ||
                empty($reset_row['hash_key']) ||
                (int) $reset_row['hash_key_expire'] < time() ||
                !hash_equals((string) $reset_row['hash_key'], hash('sha256', $reset_key))
            ) {
                kleeja_err($lang['RESET_LINK_INVALID']);
            }

            $stylee = 'get_pass_new';
            $action = 'ucp.php?go=get_pass&amp;activation_key=' . $reset_key . '&amp;uid=' . $u_id;
            $H_FORM_KEYS = kleeja_add_form_key('get_pass_new');

            if (ip('submit')) {
                $ERRORS = [];

                if (!kleeja_check_form_key('get_pass_new')) {
                    $ERRORS['form_key'] = $lang['INVALID_FORM_KEY'];
                }

                //the login trims the password, see usrcp::data()
                $new_pass = trim(p('npass'));

                if ($new_pass === '') {
                    $ERRORS['empty_fields'] = $lang['EMPTY_FIELDS'];
                } elseif ($new_pass !== trim(p('npass2'))) {
                    $ERRORS['pass_neq_pass2'] = $lang['PASS_NEQ_PASS2'];
                }

                if (empty($ERRORS)) {
                    $user_salt = $usrcp->new_salt();

                    //a new password ends the logins of every browser, see usrcp::password_token()
                    $update_query = [
                        'UPDATE' => "{$dbprefix}users",
                        'SET' =>
                            "password = :password, password_salt = :salt, new_password = '', hash_key = '', hash_key_expire = 0",
                        'WHERE' => 'id = :id',
                        'BIND' => [
                            'password' => $usrcp->kleeja_hash_password($new_pass . $user_salt),
                            'salt' => $user_salt,
                            'id' => $u_id,
                        ],
                    ];

                    extract(runHook('qr_update_newpass_activation', get_defined_vars()));

                    $SQL->build($update_query);

                    $text =
                        $lang['OK_APPLY_NEWPASS'] .
                        '<br /><a href="' .
                        $config['siteurl'] .
                        ($config['mod_writer'] ? 'login.html' : 'ucp.php?go=login') .
                        '">' .
                        $lang['LOGIN'] .
                        '</a>';
                    kleeja_info($text);
                }
            }
        } else {
            //logon before ?
            if ($usrcp->name()) {
                extract(runHook('get_pass_logon_before', get_defined_vars()));
                kleeja_info($lang['LOGINED_BEFORE']);
            }

            //_post
            $t_rmail = p('rmail');

            //no submit
            if (!ip('submit')) {
                extract(runHook('no_submit_get_pass', get_defined_vars()));
            } else {
                // submit
                $ERRORS = [];

                extract(runHook('submit_get_pass', get_defined_vars()));

                //check for form key
                if (!kleeja_check_form_key('get_pass')) {
                    $ERRORS['form_key'] = $lang['INVALID_FORM_KEY'];
                }

                if (!kleeja_check_captcha()) {
                    $ERRORS['captcha'] = $lang['WRONG_VERTY_CODE'];
                }

                if (empty(p('rmail'))) {
                    $ERRORS['empty_fields'] = $lang['EMPTY_FIELDS'];
                }

                if (
                    !preg_match(
                        '/^[_a-z0-9-]+(\.[_a-z0-9-]+)*@[a-z0-9-]+(\.[a-z0-9-]+)*(\.[a-z]{2,4})$/i',
                        trim(strtolower(p('rmail'))),
                    )
                ) {
                    $ERRORS['rmail'] = $lang['WRONG_EMAIL'];
                }

                extract(runHook('submit_get_pass2', get_defined_vars()));

                //no errors, lets do it
                if (empty($ERRORS)) {
                    $query = [
                        'SELECT' => 'u.*',
                        'FROM' => "{$dbprefix}users u",
                        'WHERE' => 'u.mail = :mail',
                        'BIND' => ['mail' => kleeja_html_encode(strtolower(trim(p('rmail'))))],
                    ];

                    extract(runHook('qr_select_mail_get_pass', get_defined_vars()));
                    $result = $SQL->build($query);

                    $row = $SQL->num_rows($result) ? $SQL->fetch_array($result) : false;
                    $SQL->freeresult($result);

                    //the answer is the same whether an account uses this email or not
                    $send = true;

                    if ($row) {
                        //the mail has the key, the database a hash of it
                        $reset_key = bin2hex(random_bytes(32));
                        $to = $row['mail'];
                        $subject = sprintf($lang['MAIL_GET_PASS_SUBJECT'], $config['sitename']);
                        $activation_link =
                            $config['siteurl'] .
                            'ucp.php?go=get_pass&activation_key=' .
                            $reset_key .
                            '&uid=' .
                            $row['id'];
                        $message = [
                            ['type' => 'text', 'content' => sprintf($lang['MAIL_HELLO'], $row['name'])],
                            [
                                'type' => 'text',
                                'content' => sprintf($lang['MAIL_GET_PASS_INTRO'], $config['sitename']),
                            ],
                            ['type' => 'button', 'link' => $activation_link, 'label' => $lang['MAIL_GET_PASS_BUTTON']],
                            ['type' => 'text', 'content' => $lang['MAIL_GET_PASS_CONFIRM']],
                            ['type' => 'text', 'content' => $lang['MAIL_GET_PASS_IGNORE']],
                            ['type' => 'text', 'content' => sprintf($lang['MAIL_REGARDS'], $config['sitename'])],
                        ];

                        $update_query = [
                            'UPDATE' => "{$dbprefix}users",
                            'SET' => "new_password = '', hash_key = :hash_key, hash_key_expire = :hash_key_expire",
                            'WHERE' => 'id = :id',
                            'BIND' => [
                                'hash_key' => hash('sha256', $reset_key),
                                'hash_key_expire' => time() + usrcp::RESET_LINK_SECONDS,
                                'id' => $row['id'],
                            ],
                        ];

                        extract(runHook('qr_update_newpass_get_pass', get_defined_vars()));
                        $SQL->build($update_query);

                        //send it
                        $send = send_mail($to, $message, $subject, $config['sitemail'], $config['sitename']);
                    }

                    if (!$send) {
                        kleeja_err($lang['CANT_SEND_NEWPASS']);
                    } else {
                        $text =
                            $lang['OK_SEND_NEWPASS'] .
                            '<br /><a href="' .
                            $config['siteurl'] .
                            ($config['mod_writer'] ? 'login.html' : 'ucp.php?go=login') .
                            '">' .
                            $lang['LOGIN'] .
                            '</a>';
                        kleeja_info($text);
                    }

                    //no need of this var
                    unset($reset_key);
                }
            }
        }

        extract(runHook('end_get_pass', get_defined_vars()));

        break;

    //
    // Wrapper for captcha file
    //
    case 'captcha':
        include PATH . 'includes/captcha.php';

        exit();

        break;

    //
    //add your own code here
    //
    default:
        $no_request = true;

        extract(runHook('default_usrcp_page', get_defined_vars()));

        if ($no_request):
            kleeja_err($lang['ERROR_NAVIGATATION']);
        endif;

        break;
} //end switch

extract(runHook('end_usrcp_page', get_defined_vars()));

//
//show style ...
//
$titlee = empty($titlee) ? $lang['USERS_SYSTEM'] : $titlee;
$stylee = empty($stylee) ? 'info' : $stylee;

//show style
if ($show_style) {
    Saaheader($titlee, $extra);
    echo $tpl->display($stylee, $styleePath);
    Saafooter();
}
