<?php

use App\Enums\AccountDeletionQuestionType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('account_deletion_questions')->exists()) {
            return;
        }

        $now = now();

        $primaryId = DB::table('account_deletion_questions')->insertGetId([
            'prompt_fa' => 'دلیل اصلی حذف حساب شما چیست؟',
            'type' => AccountDeletionQuestionType::SingleChoice->value,
            'sort_order' => 0,
            'is_active' => true,
            'scale_min' => null,
            'scale_max' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->insertOptions($primaryId, [
            'پیدا نکردن افراد مناسب',
            'نگرانی از امنیت یا حریم خصوصی',
            'کیفیت پایین گفتگوها یا رفتار نامناسب دیگران',
            'هزینه و سیستم سکه',
            'مشکلات فنی (باگ، کندی، قطعی)',
            'فقط موقتاً فاصله می‌گیرم',
            'سایر دلایل',
        ], $now);

        $areasId = DB::table('account_deletion_questions')->insertGetId([
            'prompt_fa' => 'از کدام بخش‌ها بیشتر ناراضی بودید؟ (می‌توانید چند مورد انتخاب کنید)',
            'type' => AccountDeletionQuestionType::MultiChoice->value,
            'sort_order' => 1,
            'is_active' => true,
            'scale_min' => null,
            'scale_max' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->insertOptions($areasId, [
            'مچینگ و کشف اعضا',
            'چت و پیام‌رسانی',
            'ساخت پروفایل یا آنبوردینگ',
            'قیمت‌ها و کیف پول',
            'امنیت و حس اعتماد',
            'پشتیبانی و رسیدگی به گزارش‌ها',
            'هیچ‌کدام؛ مشکل جای دیگری بود',
        ], $now);

        DB::table('account_deletion_questions')->insert([
            'prompt_fa' => 'در مجموع چقدر از تجربهٔ استفاده راضی بودید؟ (۱ = خیلی ناراضی، ۵ = خیلی راضی)',
            'type' => AccountDeletionQuestionType::Scale->value,
            'sort_order' => 2,
            'is_active' => true,
            'scale_min' => 1,
            'scale_max' => 5,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('account_deletion_questions')->insert([
            'prompt_fa' => 'اگر نکتهٔ دیگری دارید که به ما کمک کند بهتر شویم، بنویسید.',
            'type' => AccountDeletionQuestionType::FreeText->value,
            'sort_order' => 3,
            'is_active' => true,
            'scale_min' => null,
            'scale_max' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        $prompts = [
            'دلیل اصلی حذف حساب شما چیست؟',
            'از کدام بخش‌ها بیشتر ناراضی بودید؟ (می‌توانید چند مورد انتخاب کنید)',
            'در مجموع چقدر از تجربهٔ استفاده راضی بودید؟ (۱ = خیلی ناراضی، ۵ = خیلی راضی)',
            'اگر نکتهٔ دیگری دارید که به ما کمک کند بهتر شویم، بنویسید.',
        ];

        $ids = DB::table('account_deletion_questions')
            ->whereIn('prompt_fa', $prompts)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        DB::table('account_deletion_question_options')->whereIn('question_id', $ids)->delete();
        DB::table('account_deletion_questions')->whereIn('id', $ids)->delete();
    }

    /**
     * @param  list<string>  $labels
     */
    private function insertOptions(int $questionId, array $labels, mixed $now): void
    {
        $rows = [];
        foreach (array_values($labels) as $index => $label) {
            $rows[] = [
                'question_id' => $questionId,
                'label_fa' => $label,
                'sort_order' => $index,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('account_deletion_question_options')->insert($rows);
    }
};
