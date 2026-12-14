<?php

namespace Tests\Feature;

use App\Domains\Reporting\ReferenceService;
use Illuminate\Support\Facades\DB;
use Tests\DevelopmentDatabaseTestCase;

final class ReportReferenceTest extends DevelopmentDatabaseTestCase
{
    public function test_public_active_options_only(): void
    {
        $response = $this->getJson('/api/v1/reports/references?school_id='.$this->otherSchool)->assertOk()->assertCookieMissing('nara_session');
        $data = $response->json('data');
        $this->assertEqualsCanonicalizing(['categories', 'reporter_types', 'incident_locations', 'unknown'], array_keys($data));
        foreach (['categories', 'reporter_types', 'incident_locations'] as $group) {
            $this->assertNotEmpty($data[$group]);
            foreach ($data[$group] as $option) {
                $this->assertEqualsCanonicalizing(['public_id', 'code', 'label'], array_keys($option));
            }
            $this->assertSame('Belum tahu', $data['unknown'][$group]['label']);
            $this->assertSame('Lainnya', array_column($data[$group], 'label', 'code')['OTHER']);
        }
        $this->assertNull($data['unknown']['incident_locations']['code']);
    }

    public function test_empty_school_and_untrusted_host(): void
    {
        config(['nara.schools' => ['localhost' => $this->otherSchool]]);
        $this->getJson('http://localhost/api/v1/reports/references?school_id=1')->assertOk()->assertExactJson(['data' => ['categories' => [], 'reporter_types' => [], 'incident_locations' => [], 'unknown' => []]]);
        $this->getJson('http://asing.invalid/api/v1/reports/references')->assertForbidden();
    }

    public function test_inactive_and_foreign_records_filtered_even_before_rls(): void
    {
        $this->db(function () {
            // Hak master hanya SELECT. Jalankan filter yang sama terhadap baris sintetis.
            $rows = DB::query()->fromRaw("(values (1,true,'X','Uji','1'),(1,false,'Y','Nonaktif','2'),(2,true,'Z','Asing','3')) as ref(school_id,is_active,code,label,public_id)");
            $this->assertSame(['X'], array_column(app(ReferenceService::class)->active($rows), 'code'));
        });
    }
}
