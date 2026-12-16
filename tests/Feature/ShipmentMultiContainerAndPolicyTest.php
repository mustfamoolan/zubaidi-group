<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Beneficiary;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ShipmentMultiContainerAndPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->createBaseSchema();

        $migration = require database_path('migrations/2026_11_30_000001_create_shipment_containers_table.php');
        $migration->up();

        $migration2 = require database_path('migrations/2026_12_16_000001_add_extra_policy_numbers_to_shipments_table.php');
        $migration2->up();

        $migration3 = require database_path('migrations/2026_12_16_000002_add_extra_shipping_dates_to_shipments_table.php');
        $migration3->up();
    }

    private function createBaseSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('image')->nullable();
            $table->timestamps();
        });

        Schema::create('banks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('name');
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->decimal('current_balance', 15, 2)->default(0);
            $table->string('currency')->default('IQD');
            $table->timestamps();
        });

        Schema::create('bank_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_id')->constrained()->onDelete('cascade');
            $table->string('type');
            $table->decimal('amount', 15, 2);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_type')->nullable();
            $table->date('date');
            $table->timestamps();
        });

        Schema::create('beneficiaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('invoice_number')->unique();
            $table->decimal('amount_usd', 15, 2)->nullable();
            $table->decimal('exchange_rate', 15, 2)->nullable();
            $table->decimal('bank_commission', 15, 2)->default(0);
            $table->decimal('total_amount_iqd', 15, 2)->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->foreignId('bank_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('beneficiary_id')->nullable()->constrained()->nullOnDelete();
            $table->date('invoice_date');
            $table->string('beneficiary_company')->nullable();
            $table->string('status')->default('paid');
            $table->string('shipping_status')->default('not_shipped');
            $table->timestamp('last_shipping_notification_sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('status')->default('not_shipped');
            $table->string('container_number');
            $table->string('policy_number');
            $table->string('invoice_file')->nullable();
            $table->decimal('weight', 10, 2)->nullable();
            $table->string('container_size', 100)->nullable();
            $table->integer('carton_count')->nullable();
            $table->date('shipping_date');
            $table->string('received_status')->default('not_received');
            $table->date('received_date')->nullable();
            $table->string('entry_status')->default('not_entered');
            $table->date('entry_date')->nullable();
            $table->string('entry_permit_status')->default('not_received');
            $table->date('entry_permit_date')->nullable();
            $table->timestamps();
        });

        Schema::create('invoice_shipment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->onDelete('cascade');
            $table->foreignId('shipment_id')->constrained()->onDelete('cascade');
            $table->timestamps();
            $table->unique(['invoice_id', 'shipment_id']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->unsignedBigInteger('notifiable_id');
            $table->string('notifiable_type');
            $table->string('type');
            $table->text('message');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_migration_backfills_legacy_shipments_into_containers_table(): void
    {
        $company = Company::create(['name' => 'شركة قديمة']);

        $legacyId = DB::table('shipments')->insertGetId([
            'company_id' => $company->id,
            'status' => 'shipped',
            'container_number' => 'CONT-LEGACY-1',
            'policy_number' => 'POL-LEGACY-1',
            'weight' => 1200.50,
            'container_size' => '68.0 MCB',
            'carton_count' => 300,
            'shipping_date' => '2026-01-10',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Re-run migration up logic cleanly on fresh table to simulate existing data before migration
        Schema::dropIfExists('shipment_containers');
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropIndex(['policy_number']);
        });
        $migration = require database_path('migrations/2026_11_30_000001_create_shipment_containers_table.php');
        $migration->up();

        $this->assertDatabaseHas('shipment_containers', [
            'shipment_id' => $legacyId,
            'container_number' => 'CONT-LEGACY-1',
            'weight' => 1200.50,
            'container_size' => '68.0 MCB',
            'carton_count' => 300,
        ]);
    }

    public function test_can_create_and_update_shipment_with_multiple_containers(): void
    {
        $user = User::create([
            'name' => 'Tester',
            'email' => 'tester@example.com',
            'password' => bcrypt('password'),
        ]);
        $company = Company::create(['name' => 'شركة الزبيدي']);

        $response = $this->actingAs($user)->post(route('companies.shipments.store', $company), [
            'policy_number' => 'POL-1001',
            'status' => 'shipped',
            'shipping_date' => '2026-11-30',
            'containers' => [
                [
                    'container_number' => 'CONT-A1',
                    'weight' => '1500.50',
                    'container_size' => '68.0 MCB',
                    'carton_count' => '250',
                ],
                [
                    'container_number' => 'CONT-A2',
                    'weight' => '2100.25',
                    'container_size' => '40 قدم',
                    'carton_count' => '400',
                ],
            ],
        ]);

        $response->assertRedirect(route('companies.shipments.index', $company));

        $shipment = Shipment::with('containers')->where('policy_number', 'POL-1001')->firstOrFail();
        $this->assertCount(2, $shipment->containers);
        $this->assertEquals('CONT-A1', $shipment->containers[0]->container_number);
        $this->assertEquals('1500.50', $shipment->containers[0]->weight);
        $this->assertEquals('68.0 MCB', $shipment->containers[0]->container_size);
        $this->assertEquals(250, $shipment->containers[0]->carton_count);
        $this->assertEquals('CONT-A2', $shipment->containers[1]->container_number);
        $this->assertEquals('2100.25', $shipment->containers[1]->weight);
        $this->assertEquals(400, $shipment->containers[1]->carton_count);

        // Update shipment: remove one container, add another
        $updateResponse = $this->actingAs($user)->put(route('companies.shipments.update', [$company, $shipment]), [
            'policy_number' => 'POL-1001',
            'status' => 'shipped',
            'shipping_date' => '2026-11-30',
            'containers' => [
                [
                    'container_number' => 'CONT-A1-UPDATED',
                    'weight' => '1600',
                    'container_size' => '70 MCB',
                    'carton_count' => '260',
                ],
                [
                    'container_number' => 'CONT-A3',
                    'weight' => '900',
                    'container_size' => '20 قدم',
                    'carton_count' => '120',
                ],
            ],
        ]);

        $updateResponse->assertRedirect(route('companies.shipments.index', $company));
        $shipment->refresh()->load('containers');
        $this->assertCount(2, $shipment->containers);
        $this->assertEquals(['CONT-A1-UPDATED', 'CONT-A3'], $shipment->containers->pluck('container_number')->toArray());
    }

    public function test_policy_number_cannot_be_duplicated_across_all_companies_and_live_check_detects_it(): void
    {
        $user = User::create([
            'name' => 'Tester',
            'email' => 'tester2@example.com',
            'password' => bcrypt('password'),
        ]);
        $companyA = Company::create(['name' => 'الشركة الأولى']);
        $companyB = Company::create(['name' => 'الشركة الثانية']);

        $this->actingAs($user)->post(route('companies.shipments.store', $companyA), [
            'policy_number' => 'POL-UNIQUE-99',
            'status' => 'not_shipped',
            'shipping_date' => '2026-11-30',
            'containers' => [
                ['container_number' => 'CONT-1', 'weight' => '100', 'container_size' => '20', 'carton_count' => '10'],
            ],
        ])->assertRedirect();

        $existingShipment = Shipment::where('policy_number', 'POL-UNIQUE-99')->firstOrFail();

        // Attempt duplicate in a DIFFERENT company
        $dupResponse = $this->actingAs($user)->post(route('companies.shipments.store', $companyB), [
            'policy_number' => 'POL-UNIQUE-99',
            'status' => 'not_shipped',
            'shipping_date' => '2026-11-30',
            'containers' => [
                ['container_number' => 'CONT-2', 'weight' => '200', 'container_size' => '40', 'carton_count' => '20'],
            ],
        ]);
        $dupResponse->assertSessionHasErrors('policy_number');
        $this->assertEquals(1, Shipment::where('policy_number', 'POL-UNIQUE-99')->count());

        // Live check endpoint detects duplicate
        $checkResponse = $this->actingAs($user)->getJson(route('shipments.check-policy-number', [
            'policy_number' => 'POL-UNIQUE-99',
        ]));
        $checkResponse->assertOk()->assertJson([
            'exists' => true,
            'shipment' => [
                'id' => $existingShipment->id,
                'policy_number' => 'POL-UNIQUE-99',
                'company_name' => 'الشركة الأولى',
            ],
        ]);

        // Live check ignores current shipment when editing
        $ignoreSelfResponse = $this->actingAs($user)->getJson(route('shipments.check-policy-number', [
            'policy_number' => 'POL-UNIQUE-99',
            'ignore_id' => $existingShipment->id,
        ]));
        $ignoreSelfResponse->assertOk()->assertJson([
            'exists' => false,
            'shipment' => null,
        ]);
    }

    public function test_invoice_views_pdf_and_global_search_display_all_containers_separately(): void
    {
        $user = User::create([
            'name' => 'Tester',
            'email' => 'tester3@example.com',
            'password' => bcrypt('password'),
        ]);
        $company = Company::create(['name' => 'شركة الاختبار']);
        $bank = Bank::create([
            'company_id' => $company->id,
            'name' => 'مصرف الرافدين',
            'opening_balance' => 10000000,
            'current_balance' => 10000000,
            'currency' => 'IQD',
        ]);
        $beneficiary = Beneficiary::create([
            'company_id' => $company->id,
            'name' => 'شركة المستفيد',
        ]);

        $this->actingAs($user)->post(route('companies.shipments.store', $company), [
            'policy_number' => 'POL-INV-55',
            'policy_number_2' => 'POL-INV-56',
            'status' => 'shipped',
            'shipping_date' => '2026-11-30',
            'shipping_date_2' => '2026-12-05',
            'containers' => [
                ['container_number' => 'CONT-SEP-1', 'weight' => '500', 'container_size' => '30 MCB', 'carton_count' => '50'],
                ['container_number' => 'CONT-SEP-2', 'weight' => '750', 'container_size' => '45 MCB', 'carton_count' => '75'],
            ],
        ]);
        $shipment = Shipment::where('policy_number', 'POL-INV-55')->firstOrFail();

        $this->actingAs($user)->post(route('companies.invoices.store', $company), [
            'invoice_number' => 'INV-555',
            'amount_usd' => '1000',
            'exchange_rate' => '1500',
            'bank_commission' => '0',
            'bank_id' => $bank->id,
            'invoice_date' => '2026-11-30',
            'beneficiary_id' => $beneficiary->id,
            'shipping_status' => 'shipped',
            'shipments' => [$shipment->id],
        ])->assertRedirect();

        $invoice = Invoice::where('invoice_number', 'INV-555')->firstOrFail();
        $bank->refresh();
        $this->assertEquals(8500000.00, (float) $bank->current_balance);

        // Check invoice show, index, edit, print-all, and shipment views display both containers, policies, and shipping dates
        $showInv = $this->actingAs($user)->get(route('companies.invoices.show', [$company, $invoice]));
        $showInv->assertOk();
        $showInv->assertSee('CONT-SEP-1', false);
        $showInv->assertSee('CONT-SEP-2', false);
        $showInv->assertSee('POL-INV-55 \/ POL-INV-56', false);
        $showInv->assertSee('2026-11-30 \/ 2026-12-05', false);

        $indexInv = $this->actingAs($user)->get(route('companies.invoices.index', $company));
        $indexInv->assertOk();
        $indexInv->assertSee('CONT-SEP-1', false);
        $indexInv->assertSee('CONT-SEP-2', false);
        $indexInv->assertSee('POL-INV-55', false);
        $indexInv->assertSee('POL-INV-56', false);

        $editInv = $this->actingAs($user)->get(route('companies.invoices.edit', [$company, $invoice]));
        $editInv->assertOk();
        $editInv->assertSee('POL-INV-55 / POL-INV-56', false);
        $editInv->assertSee('2026-11-30 / 2026-12-05', false);

        $printAllInv = $this->actingAs($user)->get(route('companies.invoices.print-all', $company));
        $printAllInv->assertOk();
        $printAllInv->assertSee('POL-INV-55 / POL-INV-56', false);
        $printAllInv->assertSee('2026-11-30 / 2026-12-05', false);
        $printAllInv->assertSee('CONT-SEP-1', false);
        $printAllInv->assertSee('CONT-SEP-2', false);

        // Verify PDF blade view & TCPDF endpoint render all containers, policies, and shipping dates
        $pdfBladeHtml = view('invoices.pdf', [
            'company' => $company,
            'invoice' => $invoice->load(['bank', 'shipments.containers', 'beneficiary']),
        ])->render();
        $this->assertStringContainsString('CONT-SEP-1', $pdfBladeHtml);
        $this->assertStringContainsString('CONT-SEP-2', $pdfBladeHtml);
        $this->assertStringContainsString('POL-INV-55 / POL-INV-56', $pdfBladeHtml);
        $this->assertStringContainsString('2026-11-30 / 2026-12-05', $pdfBladeHtml);

        $pdfResponse = $this->actingAs($user)->get(route('companies.invoices.pdf', [$company, $invoice]));
        $pdfResponse->assertOk();
        $pdfDownloadResponse = $this->actingAs($user)->get(route('companies.invoices.download', [$company, $invoice]));
        $pdfDownloadResponse->assertOk();

        // Check shipment create, edit, index, show, print-all, quick-update
        $this->actingAs($user)->get(route('companies.shipments.create', $company))->assertOk();
        $this->actingAs($user)->get(route('companies.shipments.edit', [$company, $shipment]))->assertOk()
            ->assertSee('CONT-SEP-1', false)
            ->assertSee('CONT-SEP-2', false);
        $this->actingAs($user)->get(route('companies.shipments.index', $company))->assertOk()
            ->assertSee('CONT-SEP-1', false)
            ->assertSee('CONT-SEP-2', false);
        $this->actingAs($user)->get(route('companies.shipments.print-all', $company))->assertOk()
            ->assertSee('CONT-SEP-1', false)
            ->assertSee('CONT-SEP-2', false);
        $this->actingAs($user)->get(route('companies.shipments.quick-update', $company))->assertOk()
            ->assertSee('CONT-SEP-1', false)
            ->assertSee('CONT-SEP-2', false);

        $showShip = $this->actingAs($user)->get(route('companies.shipments.show', [$company, $shipment]));
        $showShip->assertOk();
        $showShip->assertSee('CONT-SEP-1', false);
        $showShip->assertSee('CONT-SEP-2', false);

        // Check global search finds shipment by second container number
        $search = $this->actingAs($user)
            ->withSession(['last_company_id' => $company->id])
            ->getJson(route('search.global', ['q' => 'CONT-SEP-2']));
        $search->assertOk();
        $search->assertJsonFragment([
            'title' => 'شحنة بوليصة #POL-INV-55 / POL-INV-56',
        ]);
    }

    public function test_shipment_supports_up_to_three_unique_policy_numbers(): void
    {
        $user = User::create([
            'name' => 'Tester',
            'email' => 'tester4@example.com',
            'password' => bcrypt('password'),
        ]);
        $companyA = Company::create(['name' => 'شركة أ']);
        $companyB = Company::create(['name' => 'شركة ب']);

        // Reject duplicate within same shipment
        $this->actingAs($user)->post(route('companies.shipments.store', $companyA), [
            'policy_number' => 'POL-1',
            'policy_number_2' => 'POL-1',
            'status' => 'not_shipped',
            'shipping_date' => '2026-12-16',
            'containers' => [
                ['container_number' => 'C-1', 'weight' => '100', 'container_size' => '20', 'carton_count' => '10'],
            ],
        ])->assertSessionHasErrors('policy_number_2');

        // Create shipment with 3 policy numbers and per-policy shipping dates
        $this->actingAs($user)->post(route('companies.shipments.store', $companyA), [
            'policy_number' => 'POL-1',
            'policy_number_2' => 'POL-2',
            'policy_number_3' => 'POL-3',
            'status' => 'shipped',
            'shipping_date' => '2026-12-16',
            'shipping_date_2' => '2026-12-18',
            'shipping_date_3' => '2026-12-20',
            'containers' => [
                ['container_number' => 'C-10', 'weight' => '200', 'container_size' => '40', 'carton_count' => '20'],
            ],
        ])->assertRedirect();

        $shipment = Shipment::where('policy_number', 'POL-1')->firstOrFail();
        $this->assertEquals('POL-2', $shipment->policy_number_2);
        $this->assertEquals('POL-3', $shipment->policy_number_3);
        $this->assertEquals(['POL-1', 'POL-2', 'POL-3'], $shipment->policy_numbers);
        $this->assertEquals('2026-12-16', $shipment->shipping_date->format('Y-m-d'));
        $this->assertEquals('2026-12-18', $shipment->shipping_date_2->format('Y-m-d'));
        $this->assertEquals('2026-12-20', $shipment->shipping_date_3->format('Y-m-d'));
        $this->assertEquals('2026-12-16 / 2026-12-18 / 2026-12-20', $shipment->shipping_dates_display);
        $this->assertCount(3, $shipment->policies_with_dates);

        // Live check detects POL-2 and POL-3 in another shipment
        $this->actingAs($user)->getJson(route('shipments.check-policy-number', ['policy_number' => 'POL-3']))
            ->assertOk()
            ->assertJson(['exists' => true]);

        // Live check ignores own POL-2 when editing
        $this->actingAs($user)->getJson(route('shipments.check-policy-number', [
            'policy_number' => 'POL-2',
            'ignore_id' => $shipment->id,
        ]))->assertOk()->assertJson(['exists' => false]);

        // Cannot reuse POL-2 or POL-3 in another shipment (across companies)
        $this->actingAs($user)->post(route('companies.shipments.store', $companyB), [
            'policy_number' => 'POL-NEW',
            'policy_number_2' => 'POL-3',
            'status' => 'not_shipped',
            'shipping_date' => '2026-12-16',
            'containers' => [
                ['container_number' => 'C-20', 'weight' => '300', 'container_size' => '40', 'carton_count' => '30'],
            ],
        ])->assertSessionHasErrors('policy_number_2');

        // Views & global search show and find POL-2 / POL-3 and their shipping dates
        $this->actingAs($user)->get(route('companies.shipments.show', [$companyA, $shipment]))
            ->assertOk()
            ->assertSee('POL-1', false)
            ->assertSee('POL-2', false)
            ->assertSee('POL-3', false)
            ->assertSee('2026-12-18', false)
            ->assertSee('2026-12-20', false);

        $this->actingAs($user)->get(route('companies.shipments.index', $companyA))
            ->assertOk()
            ->assertSee('2026-12-16 \/ 2026-12-18 \/ 2026-12-20', false);

        $this->actingAs($user)->get(route('companies.shipments.edit', [$companyA, $shipment]))
            ->assertOk()
            ->assertSee('POL-2', false)
            ->assertSee('POL-3', false)
            ->assertSee('2026-12-18', false)
            ->assertSee('2026-12-20', false);

        $this->actingAs($user)->get(route('companies.shipments.print-all', $companyA))
            ->assertOk()
            ->assertSee('2026-12-16 / 2026-12-18 / 2026-12-20', false);

        $this->actingAs($user)
            ->withSession(['last_company_id' => $companyA->id])
            ->getJson(route('search.global', ['q' => 'POL-3']))
            ->assertOk()
            ->assertJsonFragment(['id' => $shipment->id]);

        // Updating shipment keeps unique extra policies/dates and clears removed policy + its date
        $this->actingAs($user)->put(route('companies.shipments.update', [$companyA, $shipment]), [
            'policy_number' => 'POL-1',
            'policy_number_2' => 'POL-2-UPD',
            'policy_number_3' => '',
            'status' => 'shipped',
            'shipping_date' => '2026-12-16',
            'shipping_date_2' => '2026-12-19',
            'shipping_date_3' => '2026-12-22',
            'containers' => [
                ['container_number' => 'C-10', 'weight' => '200', 'container_size' => '40', 'carton_count' => '20'],
            ],
        ])->assertRedirect();

        $shipment->refresh();
        $this->assertEquals('POL-2-UPD', $shipment->policy_number_2);
        $this->assertNull($shipment->policy_number_3);
        $this->assertEquals('2026-12-19', $shipment->shipping_date_2->format('Y-m-d'));
        $this->assertNull($shipment->shipping_date_3);
    }

    public function test_invoices_already_linked_to_another_shipment_are_hidden_and_blocked(): void
    {
        $user = User::create([
            'name' => 'Tester',
            'email' => 'tester5@example.com',
            'password' => bcrypt('password'),
        ]);
        $company = Company::create(['name' => 'شركة الفحص']);

        $linkedInvoice = Invoice::create([
            'company_id' => $company->id,
            'invoice_number' => 'INV-LINKED-1',
            'amount_usd' => 1000,
            'exchange_rate' => 1500,
            'total_amount_iqd' => 1500000,
            'amount' => 1500000,
            'invoice_date' => '2026-12-01',
            'beneficiary_company' => 'شركة مستفيدة 1',
            'status' => 'paid',
            'shipping_status' => 'shipped',
        ]);

        $freeInvoice = Invoice::create([
            'company_id' => $company->id,
            'invoice_number' => 'INV-FREE-2',
            'amount_usd' => 2000,
            'exchange_rate' => 1500,
            'total_amount_iqd' => 3000000,
            'amount' => 3000000,
            'invoice_date' => '2026-12-02',
            'beneficiary_company' => 'شركة مستفيدة 2',
            'status' => 'paid',
            'shipping_status' => 'not_shipped',
        ]);

        // Create Shipment 1 linked to INV-LINKED-1
        $this->actingAs($user)->post(route('companies.shipments.store', $company), [
            'policy_number' => 'POL-SH1',
            'status' => 'shipped',
            'shipping_date' => '2026-12-16',
            'invoices' => [$linkedInvoice->id],
            'containers' => [
                ['container_number' => 'C-100', 'weight' => '100', 'container_size' => '40', 'carton_count' => '10'],
            ],
        ])->assertRedirect();

        $shipment1 = Shipment::where('policy_number', 'POL-SH1')->firstOrFail();

        // Create Shipment form must show INV-FREE-2 and hide INV-LINKED-1
        $this->actingAs($user)->get(route('companies.shipments.create', $company))
            ->assertOk()
            ->assertSee('INV-FREE-2')
            ->assertDontSee('INV-LINKED-1');

        // Direct store attempt with INV-LINKED-1 must fail validation
        $this->actingAs($user)->post(route('companies.shipments.store', $company), [
            'policy_number' => 'POL-SH2',
            'status' => 'not_shipped',
            'shipping_date' => '2026-12-16',
            'invoices' => [$linkedInvoice->id],
            'containers' => [
                ['container_number' => 'C-200', 'weight' => '100', 'container_size' => '20', 'carton_count' => '10'],
            ],
        ])->assertSessionHasErrors('invoices');

        $this->assertDatabaseMissing('shipments', ['policy_number' => 'POL-SH2']);

        // Create Shipment 2 with INV-FREE-2
        $this->actingAs($user)->post(route('companies.shipments.store', $company), [
            'policy_number' => 'POL-SH2',
            'status' => 'not_shipped',
            'shipping_date' => '2026-12-16',
            'invoices' => [$freeInvoice->id],
            'containers' => [
                ['container_number' => 'C-200', 'weight' => '100', 'container_size' => '20', 'carton_count' => '10'],
            ],
        ])->assertRedirect();

        $shipment2 = Shipment::where('policy_number', 'POL-SH2')->firstOrFail();

        // Edit Shipment 1 shows INV-LINKED-1 (its own) and hides INV-FREE-2 (linked to Shipment 2)
        $this->actingAs($user)->get(route('companies.shipments.edit', [$company, $shipment1]))
            ->assertOk()
            ->assertSee('INV-LINKED-1')
            ->assertDontSee('INV-FREE-2');

        // Direct update of Shipment 2 with INV-LINKED-1 must fail validation
        $this->actingAs($user)->put(route('companies.shipments.update', [$company, $shipment2]), [
            'policy_number' => 'POL-SH2',
            'status' => 'not_shipped',
            'shipping_date' => '2026-12-16',
            'invoices' => [$linkedInvoice->id],
            'containers' => [
                ['container_number' => 'C-200', 'weight' => '100', 'container_size' => '20', 'carton_count' => '10'],
            ],
        ])->assertSessionHasErrors('invoices');

        // Direct attachInvoice on Shipment 2 with INV-LINKED-1 must fail validation
        $this->actingAs($user)->post(route('companies.shipments.attach-invoice', [$company, $shipment2]), [
            'invoice_id' => $linkedInvoice->id,
        ])->assertSessionHasErrors('invoice_id');

        $this->assertCount(1, $linkedInvoice->fresh()->shipments);

        // Also from Invoice side: cannot attach a 2nd shipment or sync >1 shipment to an invoice
        $this->actingAs($user)->post(route('companies.invoices.attach-shipment', [$company, $linkedInvoice]), [
            'shipment_id' => $shipment2->id,
        ])->assertSessionHasErrors('shipment_id');

        $beneficiary = Beneficiary::create([
            'company_id' => $company->id,
            'name' => 'مستفيد فحص',
        ]);
        $this->actingAs($user)->post(route('companies.invoices.store', $company), [
            'invoice_number' => 'INV-TWO-SH',
            'amount_usd' => '500',
            'exchange_rate' => '1500',
            'bank_commission' => '0',
            'invoice_date' => '2026-12-03',
            'beneficiary_id' => $beneficiary->id,
            'shipping_status' => 'shipped',
            'shipments' => [$shipment1->id, $shipment2->id],
        ])->assertSessionHasErrors('shipments');

        $this->actingAs($user)->put(route('companies.invoices.update', [$company, $linkedInvoice]), [
            'invoice_number' => $linkedInvoice->invoice_number,
            'amount_usd' => '1000',
            'exchange_rate' => '1500',
            'bank_commission' => '0',
            'invoice_date' => '2026-12-01',
            'beneficiary_id' => $beneficiary->id,
            'shipping_status' => 'shipped',
            'shipments' => [$shipment1->id, $shipment2->id],
        ])->assertSessionHasErrors('shipments');

        $this->assertCount(1, $linkedInvoice->fresh()->shipments);
    }

    public function test_container_number_cannot_be_duplicated_and_live_check_detects_it(): void
    {
        $user = User::create([
            'name' => 'Tester',
            'email' => 'tester6@example.com',
            'password' => bcrypt('password'),
        ]);
        $companyA = Company::create(['name' => 'شركة أ']);
        $companyB = Company::create(['name' => 'شركة ب']);

        // Reject duplicate container numbers inside same shipment
        $this->actingAs($user)->post(route('companies.shipments.store', $companyA), [
            'policy_number' => 'POL-CONT-SAME',
            'status' => 'not_shipped',
            'shipping_date' => '2026-12-16',
            'containers' => [
                ['container_number' => 'CONT-DUP', 'weight' => '100', 'container_size' => '20', 'carton_count' => '10'],
                ['container_number' => 'CONT-DUP', 'weight' => '200', 'container_size' => '40', 'carton_count' => '20'],
            ],
        ])->assertSessionHasErrors('containers.1.container_number');

        // Create shipment in Company A with unique container numbers
        $this->actingAs($user)->post(route('companies.shipments.store', $companyA), [
            'policy_number' => 'POL-CONT-OK',
            'status' => 'shipped',
            'shipping_date' => '2026-12-16',
            'containers' => [
                ['container_number' => 'CONT-UNIQ-1', 'weight' => '100', 'container_size' => '20', 'carton_count' => '10'],
                ['container_number' => 'CONT-UNIQ-2', 'weight' => '200', 'container_size' => '40', 'carton_count' => '20'],
            ],
        ])->assertRedirect();

        $shipmentA = Shipment::where('policy_number', 'POL-CONT-OK')->firstOrFail();

        // Live AJAX check detects CONT-UNIQ-2 and returns shipment metadata
        $this->actingAs($user)
            ->getJson(route('shipments.check-container-number', ['container_number' => 'CONT-UNIQ-2']))
            ->assertOk()
            ->assertJson([
                'exists' => true,
                'shipment' => [
                    'id' => $shipmentA->id,
                    'company_name' => 'شركة أ',
                    'policy_number' => 'POL-CONT-OK',
                ],
            ]);

        // Live AJAX check ignores own shipment when editing
        $this->actingAs($user)
            ->getJson(route('shipments.check-container-number', [
                'container_number' => 'CONT-UNIQ-2',
                'ignore_id' => $shipmentA->id,
            ]))
            ->assertOk()
            ->assertJson([
                'exists' => false,
                'shipment' => null,
            ]);

        // Cannot reuse CONT-UNIQ-2 in another company's shipment
        $this->actingAs($user)->post(route('companies.shipments.store', $companyB), [
            'policy_number' => 'POL-CONT-B',
            'status' => 'not_shipped',
            'shipping_date' => '2026-12-16',
            'containers' => [
                ['container_number' => 'CONT-UNIQ-2', 'weight' => '300', 'container_size' => '40', 'carton_count' => '30'],
            ],
        ])->assertSessionHasErrors('containers.0.container_number');

        // Updating shipment A keeping its own container number succeeds
        $this->actingAs($user)->put(route('companies.shipments.update', [$companyA, $shipmentA]), [
            'policy_number' => 'POL-CONT-OK',
            'status' => 'shipped',
            'shipping_date' => '2026-12-16',
            'containers' => [
                ['container_number' => 'CONT-UNIQ-1', 'weight' => '120', 'container_size' => '20', 'carton_count' => '12'],
                ['container_number' => 'CONT-UNIQ-2', 'weight' => '220', 'container_size' => '40', 'carton_count' => '22'],
            ],
        ])->assertRedirect();

        // Create view renders container duplicate alert & check URL
        $this->actingAs($user)->get(route('companies.shipments.create', $companyB))
            ->assertOk()
            ->assertSee(route('shipments.check-container-number'), false)
            ->assertSee('تنبيه: رقم الحاوية موجود مسبقاً في شحنة أخرى!', false);
    }
}
