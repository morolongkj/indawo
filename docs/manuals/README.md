# User manuals

One PDF per role, plus the platform super admin and customer guides. Each manual explains the screens that role uses, step by step.

| Manual | For |
|---|---|
| [Organisation Admin](indawo-user-manual-organisation-admin.pdf) | Sets the organisation up; full access |
| [Branch Manager](indawo-user-manual-branch-manager.pdf) | Day-to-day operations of assigned branches |
| [Booking Officer](indawo-user-manual-booking-officer.pdf) | Bookings and quotations |
| [Receptionist](indawo-user-manual-receptionist.pdf) | Front desk: walk-ins, arrivals, check-in/out |
| [Event Manager](indawo-user-manual-event-manager.pdf) | Events, programmes and ticketing |
| [Kitchen Manager](indawo-user-manual-kitchen-manager.pdf) | Menus, catering orders and the kitchen schedule |
| [Finance Officer](indawo-user-manual-finance-officer.pdf) | Quotations, invoices, payments, refunds, reports |
| [Facilities Manager](indawo-user-manual-facilities-manager.pdf) | Resources, maintenance, housekeeping, tasks |
| [Housekeeper](indawo-user-manual-housekeeper.pdf) | Cleaning assigned rooms, reporting issues |
| [Housekeeping Supervisor](indawo-user-manual-housekeeping-supervisor.pdf) | Assigning and inspecting room cleaning |
| [Ticket Scanner](indawo-user-manual-ticket-scanner.pdf) | Scanning tickets at the door |
| [Staff](indawo-user-manual-staff.pdf) | Working on assigned tasks |
| [Platform Super Admin](indawo-user-manual-super-admin.pdf) | Operating the Indawo platform |
| [Customer](indawo-user-manual-customer.pdf) | Booking online and using the customer portal |

## In the app

* **Staff:** menu under your name → **User manual**. *Download my guide* builds a personal manual covering exactly the screens that person can use (their permissions and the organisation's enabled modules), with the organisation's logo and colours. Each role's manual is also listed: people who manage roles see all of them, everyone else sees their own.
* **Platform super admins:** **User manual** in the platform top bar.
* **Customers:** customer portal → **Profile** → *Download the customer guide*.

## Regenerating these files

The content lives in `backend/app/Views/manuals/sections/` (one file per topic, shared between manuals); which topics each manual contains is defined in `backend/app/Core/Help/ManualCatalog.php`. After changing either, regenerate:

```bash
cd backend
php spark indawo:manuals --url https://app.example.com   # address printed in the manuals
php spark indawo:manuals --only receptionist             # just one manual
```
