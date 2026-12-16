<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\DevelopmentDatabaseTestCase;

final class PublicEducationTest extends DevelopmentDatabaseTestCase
{
    public function test_public_content_filters_drafts_inactive_and_future_and_exposes_only_safe_fields(): void
    {
        $token = 'Sintetis'.Str::random(10);
        $categoryCode = 'TEST_'.Str::upper(Str::random(12));
        $category = -random_int(1000000, 999999999);
        $hiddenCategory = $category - 1000000000;
        $user = $hiddenCategory - 1000000000;
        $employee = $user - 1000000000;
        $contentId = $employee - 1000000000;
        $mediaId = $contentId - 1000000000;
        $publishedId = (string) Str::uuid();
        $draftId = (string) Str::uuid();
        $futureId = (string) Str::uuid();
        $inactiveId = (string) Str::uuid();
        $hiddenId = (string) Str::uuid();
        $objectKey = (string) Str::uuid();

        $this->db(function () use ($category, $hiddenCategory, $categoryCode, $user, $employee, $contentId, $mediaId, $token, $publishedId, $draftId, $futureId, $inactiveId, $hiddenId, $objectKey) {
            DB::table('auth.user_m')->insert(['school_id' => 1, 'user_id' => $user, 'username' => 'edu'.abs($user), 'password_hash' => 'disabled', 'state' => 'ACTIVE']);
            DB::table('school.employee_m')->insert(['school_id' => 1, 'employee_id' => $employee, 'user_id' => $user,
                'staff_no' => 'EDU'.abs($employee), 'full_name' => 'Editor Sintetis']);
            DB::table('education.content_category_m')->insert([
                ['school_id' => 1, 'content_category_id' => $category, 'code' => $categoryCode, 'label' => 'Kategori Sintetis', 'is_active' => true],
                ['school_id' => 1, 'content_category_id' => $hiddenCategory, 'code' => $categoryCode.'_HIDDEN', 'label' => 'Tersembunyi', 'is_active' => false],
            ]);
            foreach ([
                [$publishedId, $category, now()->subDay(), true],
                [$draftId, $category, null, true],
                [$futureId, $category, now()->addDay(), true],
                [$inactiveId, $category, now()->subDay(), false],
                [$hiddenId, $hiddenCategory, now()->subDay(), true],
            ] as $offset => [$publicId, $categoryId, $publishedAt, $active]) {
                DB::table('education.content_t')->insert([
                    'school_id' => 1, 'content_id' => $contentId - $offset, 'public_id' => $publicId, 'content_category_id' => $categoryId,
                    'employee_id' => $employee, 'title' => $token, 'body' => "Isi aman\n<script>alert(1)</script>",
                    'published_at' => $publishedAt, 'is_active' => $active,
                ]);
            }
            foreach (['PENDING', 'BLOCKED', 'CLEAN'] as $offset => $scan) {
                DB::table('education.content_media_t')->insert([
                    'school_id' => 1, 'content_media_id' => $mediaId - $offset, 'content_id' => $contentId, 'object_key' => $scan === 'CLEAN' ? $objectKey : (string) Str::uuid(),
                    'mime' => 'image/png', 'size_bytes' => 100, 'scan_state' => $scan,
                ]);
            }
        });

        $categories = $this->getJson('/api/v1/education/categories')->assertOk()->json('data');
        $this->assertContains($categoryCode, array_column($categories, 'code'));
        $this->assertNotContains($categoryCode.'_HIDDEN', array_column($categories, 'code'));
        $response = $this->getJson('/api/v1/education?category='.$categoryCode.'&search='.$token)->assertOk();
        $response->assertJsonCount(1, 'data')->assertJsonPath('data.0.public_id', $publishedId)
            ->assertJsonPath('meta.has_more', false)->assertJsonPath('meta.page', 1);
        $this->assertSame(['public_id', 'title', 'summary', 'published_at', 'category'], array_keys($response->json('data.0')));
        $this->assertStringNotContainsString($objectKey, $response->getContent());
        $detail = $this->getJson('/api/v1/education/'.$publishedId)->assertOk()->assertJsonPath('data.title', $token);
        $this->assertSame(['public_id', 'title', 'body', 'published_at', 'category'], array_keys($detail->json('data')));
        $this->assertStringNotContainsString($objectKey, $detail->getContent());
        foreach ([$draftId, $futureId, $inactiveId, $hiddenId] as $id) {
            $this->getJson('/api/v1/education/'.$id)->assertNotFound();
        }
        $this->getJson('/api/v1/education/not-a-uuid')->assertNotFound();
        $this->getJson('/api/v1/education?category='.$categoryCode.'&search='.$token.'&page=2')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/education?search='.str_repeat('a', 101))->assertUnprocessable();
        $this->getJson('/api/v1/education/'.$publishedId.'/media/'.Str::uuid())->assertNotFound();
    }

    public function test_public_faq_excludes_archived_and_other_school(): void
    {
        $faqId = -random_int(1000000, 999999999);
        $question = 'Pertanyaan sintetis '.Str::random(12);
        $hidden = 'Arsip sintetis '.Str::random(12);
        $foreign = 'Asing sintetis '.Str::random(12);
        $this->db(function () use ($question, $hidden, $faqId) {
            DB::table('education.faq_m')->insert([
                ['school_id' => 1, 'faq_id' => $faqId, 'question' => $question, 'answer' => 'Jawaban sintetis', 'is_active' => true],
                ['school_id' => 1, 'faq_id' => $faqId - 1, 'question' => $hidden, 'answer' => 'Tidak tampil', 'is_active' => false],
            ]);
        });
        $this->db(fn () => DB::table('education.faq_m')->insert(['school_id' => $this->otherSchool, 'faq_id' => $faqId - 2, 'question' => $foreign, 'answer' => 'Asing']), $this->otherSchool);
        $response = $this->getJson('/api/v1/faq')->assertOk()->assertCookieMissing('nara_session');
        $questions = array_column($response->json('data'), 'question');
        $this->assertContains($question, $questions);
        $this->assertNotContains($hidden, $questions);
        $this->assertNotContains($foreign, $questions);
        $this->assertSame(['public_id', 'question', 'answer'], array_keys(collect($response->json('data'))->firstWhere('question', $question)));
    }
}
