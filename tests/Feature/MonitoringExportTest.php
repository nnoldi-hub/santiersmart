<?php

namespace Tests\Feature;

use App\Modules\Orders\Mail\OrderToSupplier;
use App\Modules\Sites\Models\Site;
use App\Modules\Tenancy\Enums\Role;
use App\Shared\Backup\BackupMailer;
use App\Shared\Monitoring\ErrorAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/** v1.10: email la erori, verificarea zilnică, backup criptat pe email, export date firmă, „Trimis prin”. */
class MonitoringExportTest extends TestCase
{
    use CreatesSupplyData;
    use InteractsWithTenants;
    use RefreshDatabase;

    /** emailurile trimise prin mailerul „array” */
    private function sentMessages()
    {
        return app('mailer')->getSymfonyTransport()->messages();
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array']);
    }

    public function test_server_errors_are_emailed_once_per_hour(): void
    {
        config(['sitesupply.monitoring.in_tests' => true, 'sitesupply.platform.admins' => 'noldi@exemplu.test']);

        // aceeași eroare apărută de două ori în același loc din cod → un singur email
        foreach ([1, 2] as $attempt) {
            ErrorAlert::notify(new \RuntimeException('Ceva s-a stricat'));
        }

        $this->assertCount(1, $this->sentMessages());
        $email = $this->sentMessages()->first()->getOriginalMessage();
        $this->assertStringContainsString('Eroare', $email->getSubject());
        $this->assertStringContainsString('Ceva s-a stricat', $email->getTextBody());

        config(['sitesupply.monitoring.enabled' => false]);
        ErrorAlert::notify(new \LogicException('Alta'));
        $this->assertCount(1, $this->sentMessages());
    }

    public function test_daily_health_check_reports_a_missing_backup(): void
    {
        config(['sitesupply.platform.admins' => 'noldi@exemplu.test', 'sitesupply.inbox.enabled' => false]);
        // folder de lucru separat, ca testul să nu atingă backup-urile reale de pe calculator
        $storage = sys_get_temp_dir().'/sitesupply-sanatate-'.uniqid();
        @mkdir($storage.'/app/backups', 0750, true);
        @mkdir($storage.'/logs', 0750, true);
        app()->useStoragePath($storage);
        $dir = storage_path('app/backups');

        $this->artisan('sitesupply:sanatate')->expectsOutputToContain('Nu există niciun backup')->assertFailed();
        $this->assertStringContainsString('backup', $this->sentMessages()->last()->getOriginalMessage()->getTextBody());

        file_put_contents($dir.'/baza-test.sql.gz', gzencode('-- test'));
        $this->artisan('sitesupply:sanatate')->expectsOutputToContain('✓ Backup: baza-test.sql.gz')->assertSuccessful();
        @unlink($dir.'/baza-test.sql.gz');
    }

    public function test_backup_is_emailed_only_encrypted(): void
    {
        $file = sys_get_temp_dir().'/baza-test-'.uniqid().'.sql.gz';
        file_put_contents($file, gzencode('CREATE TABLE x (id int);'));

        config(['sitesupply.backup.email' => 'arhiva@exemplu.test', 'sitesupply.backup.password' => 'scurta']);
        try {
            app(BackupMailer::class)->send($file);
            $this->fail('Trebuia să refuze parola scurtă.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('12 caractere', $e->getMessage());
        }
        $this->assertCount(0, $this->sentMessages());

        config(['sitesupply.backup.password' => 'o-parola-destul-de-lunga']);
        $this->assertStringContainsString('trimisă pe email', app(BackupMailer::class)->send($file));
        $attachments = $this->sentMessages()->first()->getOriginalMessage()->getAttachments();
        $this->assertCount(1, $attachments);
        $this->assertStringEndsWith('.zip', $attachments[0]->getFilename());
        @unlink($file);
    }

    public function test_company_data_export_contains_only_own_data_without_passwords(): void
    {
        $other = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($other);
        $this->makeSite(['name' => 'Șantierul altei firme']);

        $admin = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($admin);
        $this->makeSite(['name' => 'Bloc Militari']);
        $this->makeSupplier(['name' => 'Dedeman']);

        $response = $this->get(route('company.export'))->assertOk()->assertDownload();
        $book = IOFactory::load($response->baseResponse->getFile()->getPathname());
        $names = $book->getSheetNames();
        $this->assertContains('Firma', $names);
        $this->assertContains('Șantiere', $names);
        $this->assertContains('Furnizori', $names);
        $this->assertContains('Utilizatori', $names);

        $sites = $book->getSheetByName('Șantiere')->toArray();
        $this->assertContains('Bloc Militari', array_column($sites, array_search('name', $sites[0], true)));
        $this->assertNotContains('Șantierul altei firme', array_merge(...$sites));
        $this->assertNotContains('password', $book->getSheetByName('Utilizatori')->toArray()[0]);

        // doar administratorul firmei
        $buyer = $this->createTenantUser(Role::Procurement, $admin->tenant);
        $this->actingAsTenantUser($buyer)->get(route('company.export'))->assertForbidden();
    }

    public function test_order_emails_from_the_product_say_sent_via(): void
    {
        $mail = new OrderToSupplier('Comanda CMD-1', "Bună ziua,\nComanda.", '%PDF', 'c.pdf');

        $this->assertStringNotContainsString('Trimis prin', $mail->render());   // instalarea prietenului

        config(['sitesupply.saas.signup' => true]);
        $this->assertStringContainsString('Trimis prin', $mail->render());
    }
}
