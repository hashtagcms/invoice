<?php

/**
 * Test bootstrap.
 *
 * The admin model extends `HashtagCms\Models\AdminBaseModel` from the heavyweight
 * `hashtagcms/hashtagcms` core. When core is not installed the admin tests skip themselves;
 * nothing else in the package needs core.
 */

require __DIR__ . '/../vendor/autoload.php';
