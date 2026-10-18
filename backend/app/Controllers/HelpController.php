<?php

namespace App\Controllers;

use App\Core\Help\ManualService;
use App\Core\Http\ApiController;
use CodeIgniter\HTTP\ResponseInterface;

/** Downloadable user manuals for staff, platform admins and portal customers. */
final class HelpController extends ApiController
{
    /** Staff: the manuals this user may download. */
    public function manuals(): ResponseInterface
    {
        return $this->ok(['roles' => ManualService::make()->available()]);
    }

    /** Staff: a personal guide covering exactly what this user can access. */
    public function myManual(): ResponseInterface
    {
        [$bytes, $name] = ManualService::make()->personalPdf();

        return $this->download($bytes, $name);
    }

    /** Staff: the manual for one role (own roles, or any role for people who manage roles). */
    public function roleManual(string $role): ResponseInterface
    {
        [$bytes, $name] = ManualService::make()->rolePdf($role);

        return $this->download($bytes, $name);
    }

    public function platformManual(): ResponseInterface
    {
        [$bytes, $name] = ManualService::make()->specialPdf('super_admin');

        return $this->download($bytes, $name);
    }

    public function customerManual(): ResponseInterface
    {
        [$bytes, $name] = ManualService::make()->specialPdf('customer');

        return $this->download($bytes, $name);
    }
}
