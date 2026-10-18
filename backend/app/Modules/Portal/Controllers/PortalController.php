<?php

namespace App\Modules\Portal\Controllers;

use App\Core\Http\ApiController;
use App\Core\Portal\PortalScope;
use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Customers\Services\CustomerService;
use CodeIgniter\HTTP\ResponseInterface;

final class PortalController extends ApiController
{
    /** Profile plus the portal sections relevant to this organisation's enabled modules. */
    public function me(): ResponseInterface
    {
        $tenant = $this->context()->tenant();
        $customer = CustomerService::present((new CustomerModel())->find(PortalScope::customerId()));
        $modules = service('moduleService');
        $sections = [];
        foreach (['bookings' => 'bookings', 'stays' => 'accommodation', 'events' => 'events', 'tickets' => 'ticketing', 'quotations' => 'finance', 'invoices' => 'finance', 'payments' => 'payments', 'documents' => 'documents', 'reviews' => 'marketplace'] as $section => $module) {
            if ($modules->isEnabled($module, $tenant['id'])) {
                $sections[] = $section;
            }
        }

        return $this->ok([
            'customer' => array_intersect_key($customer, array_flip(['id', 'customer_number', 'display_name', 'name', 'organisation_name', 'email', 'phone'])),
            'organisation' => ['name' => $tenant['name'], 'slug' => $tenant['slug'], 'currency' => $tenant['currency'], 'email' => $tenant['email'], 'phone' => $tenant['phone']],
            'scope' => $this->context()->customerScope(),
            'sections' => $sections,
        ]);
    }

    public function update(): ResponseInterface
    {
        $data = $this->validated(['name' => 'permit_empty|string|min_length[2]|max_length[150]', 'phone' => 'permit_empty|string|max_length[50]']);
        if (! PortalScope::isFull()) {
            throw new \App\Core\Exceptions\ForbiddenException('Sign in with an emailed portal link to update your profile.');
        }
        $data = array_filter($data, static fn ($v) => $v !== null && $v !== '');
        if ($data !== []) {
            (new CustomerModel())->update(PortalScope::customerId(), $data);
            service('audit')->log('customer.portal_profile_updated', 'customer', PortalScope::customerId(), null, $data);
        }

        return $this->me();
    }
}
