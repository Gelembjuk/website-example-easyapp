<?php
/*
 * index.php for hosting that can only show public_html (layout B in docs/DEPLOY.md).
 *
 * The site lives OUTSIDE the folder the domain shows (e.g. /home/you/site), and only the
 * contents of its public/ folder are copied into public_html. This file takes the place of
 * public/index.php there. Uploaded pictures go to public_html/media/, where the domain shows them.
 *
 * The deploy scripts write the site's real path in place of __APP_PATH__.
 */
define('SITE_PUBLIC_DIR', __DIR__);

$action = require_once('__APP_PATH__/app/initialize.php');

$action->action()->standardOutput();
