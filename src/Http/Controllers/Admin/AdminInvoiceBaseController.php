<?php

namespace HashtagCms\Invoice\Http\Controllers\Admin;

use HashtagCms\Core\Helpers\Message;
use HashtagCms\Http\Controllers\Admin\BaseAdminController;

class AdminInvoiceBaseController extends BaseAdminController
{
    /** Site the admin is currently working in. */
    protected function siteId(): int
    {
        return (int) htcms_get_siteId_for_admin();
    }

    protected function deniedRead()
    {
        return htcms_admin_view('common.error', Message::getReadError(['backUrl' => $this->getBackURL()]));
    }

    protected function deniedWrite()
    {
        return htcms_admin_view('common.error', Message::getWriteError(['backUrl' => $this->getBackURL()]));
    }
}
