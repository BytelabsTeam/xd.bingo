<?php

namespace Database\Seeders;

use App\Enums\TruthOrDareCategoryCode;
use App\Models\TruthOrDareQuestion;
use App\Models\TruthOrDareQuestionCategory;
use Illuminate\Database\Seeder;

class TruthOrDareQuestionsSeeder extends Seeder
{
    public function run(): void
    {
        $samples = [
            TruthOrDareCategoryCode::Truth->value => [
                ['en' => 'What is your most embarrassing moment?', 'fa' => 'شرم‌آورترین لحظه‌ات چی بود؟'],
                ['en' => 'Who was your first crush?', 'fa' => 'اولین کسی که دوستش داشتی کی بود؟'],
                ['en' => 'What is a secret talent you have?', 'fa' => 'چه استعدادی داری که کمتر کسی می‌داند؟'],
                ['en' => 'What is the biggest lie you have ever told?', 'fa' => 'بزرگ‌ترین دروغی که گفتی چی بود؟'],
                ['en' => 'What song do you secretly love?', 'fa' => 'کدوم آهنگ رو مخفیانه دوست داری؟'],
                ['en' => 'What is your guilty pleasure?', 'fa' => 'گناه لذت‌بخش تو چیه؟'],
                ['en' => 'Have you ever ghosted someone?', 'fa' => 'تا حالا کسی رو گhost کردی؟'],
                ['en' => 'What is the worst date you have been on?', 'fa' => 'بدترین قراری که رفتی چطور بود؟'],
                ['en' => 'What is something you are insecure about?', 'fa' => 'در مورد چی احساس ناامنی می‌کنی؟'],
                ['en' => 'What is the kindest thing someone has done for you?', 'fa' => 'مهربان‌ترین کاری که کسی برات کرد چی بود؟'],
            ],
            TruthOrDareCategoryCode::TruthAdult->value => [
                ['en' => 'What is your biggest turn-on?', 'fa' => 'بیشترین چیزی که تو رو جذب می‌کنه چیه؟'],
                ['en' => 'What is your wildest fantasy?', 'fa' => 'دیوانه‌وارترین فانتزی‌ات چیه؟'],
                ['en' => 'What is the most adventurous thing you have done?', 'fa' => 'ماجراجویانه‌ترین کاری که کردی چی بود؟'],
                ['en' => 'What is something you have never told a partner?', 'fa' => 'چیزی هست که هیچ‌وقت به partner نگفتی؟'],
                ['en' => 'What attracts you most in someone?', 'fa' => 'بیشترین چیزی که در کسی جذبت می‌کنه چیه؟'],
                ['en' => 'What is your love language?', 'fa' => 'زبان عشق تو چیه؟'],
                ['en' => 'Have you ever had a crush on a friend?', 'fa' => 'تا حالا به دوستت علاقه‌مند شدی؟'],
                ['en' => 'What is the boldest message you have sent?', 'fa' => 'جسورانه‌ترین پیامی که فرستادی چی بود؟'],
                ['en' => 'What would your perfect night look like?', 'fa' => 'شب ایده‌آلت چطوریه؟'],
                ['en' => 'What is something you find irresistibly attractive?', 'fa' => 'چی رو غیرقابل مقاومت می‌دونی؟'],
            ],
            TruthOrDareCategoryCode::Dare->value => [
                ['en' => 'Send a voice message saying something nice.', 'fa' => 'یه ویس بفرست و یه چیز خوب بگو.'],
                ['en' => 'Describe your ideal date in detail.', 'fa' => 'قرار ایده‌آلت رو با جزئیات توضیح بده.'],
                ['en' => 'Share your most-used emoji and explain why.', 'fa' => 'پرکاربردترین ایموجیت رو بفرست و بگو چرا.'],
                ['en' => 'Tell a joke right now.', 'fa' => 'الان یه جوک بگو.'],
                ['en' => 'Send a selfie making a funny face.', 'fa' => 'یه سلفی با چهره خنده‌دار بفرست.'],
                ['en' => 'Compliment your partner in three sentences.', 'fa' => 'در سه جمله به طرف مقابلت تعریف کن.'],
                ['en' => 'Share the last song you listened to.', 'fa' => 'آخرین آهنگی که گوش دادی رو بفرست.'],
                ['en' => 'Do your best impression of a celebrity.', 'fa' => 'بهترین تقلید از یه سلبریتی رو انجام بده.'],
                ['en' => 'Write a short poem about today.', 'fa' => 'یه شعر کوتاه درباره امروز بنویس.'],
                ['en' => 'Share three things you like about your partner.', 'fa' => 'سه چیز که از طرف مقابلت دوست داری رو بگو.'],
            ],
            TruthOrDareCategoryCode::DareAdult->value => [
                ['en' => 'Send a flirty message without using the word love.', 'fa' => 'یه پیام شیطنت‌آمیز بفرست بدون کلمه عشق.'],
                ['en' => 'Describe your type in detail.', 'fa' => 'تایپ idealت رو با جزئیات توضیح بده.'],
                ['en' => 'Share your best pickup line.', 'fa' => 'بهترین جمله آشنایی‌ات رو بگو.'],
                ['en' => 'Send a wink selfie.', 'fa' => 'یه سلفی با چشمک بفرست.'],
                ['en' => 'Write what you find attractive about your partner.', 'fa' => 'بنویس چی در طرف مقابلت جذابه.'],
                ['en' => 'Describe your perfect kiss.', 'fa' => 'بوسه ایده‌آلت رو توصیف کن.'],
                ['en' => 'Send a voice note whispering something sweet.', 'fa' => 'یه ویس آروم و شیرین بفرست.'],
                ['en' => 'Share a bold truth about attraction.', 'fa' => 'یه حقیقت جسورانه درباره جذابیت بگو.'],
                ['en' => 'Text something you have wanted to say.', 'fa' => 'چیزی که می‌خواستی بگی رو بنویس.'],
                ['en' => 'Give your partner a playful nickname.', 'fa' => 'یه لقب شیطون به طرف مقابلت بده.'],
            ],
        ];

        foreach ($samples as $code => $questions) {
            $category = TruthOrDareQuestionCategory::query()
                ->where('code', $code)
                ->first();

            if ($category === null) {
                continue;
            }

            foreach ($questions as $question) {
                TruthOrDareQuestion::query()->updateOrCreate(
                    [
                        'category_id' => $category->id,
                        'content_en' => $question['en'],
                    ],
                    [
                        'content_fa' => $question['fa'],
                        'is_active' => true,
                    ],
                );
            }
        }
    }
}
