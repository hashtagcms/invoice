<?php

namespace HashtagCms\Invoice\Tests\Fixtures;

/**
 * Lets the admin controllers run in tests without a CMS user/permission set-up.
 */
trait AllowsEverything
{
    protected function checkPolicy($rights = '', $resource = null, $module = null)
    {
        return true;
    }
}
