<?php

/** Code-owned onboarding step defaults — structure/order/keys are deploy-locked; DB overlays prompts/titles. */
return array (
  0 => 
  array (
    'key' => 'base_data_display_name',
    'kind' => 'base_data_display_name',
    'tag_type' => NULL,
    'tag_types' => 
    array (
    ),
    'assignment_type' => NULL,
    'single_question_only' => false,
    'sort_order' => 10,
    'prompts' => 
    array (
      'ask' => 
      array (
        'fa' => 'برای شروع، اسمی که دوست داری توی پروفایلت بیاد چیه؟ ✨',
        'en' => 'Let\'s start — what name would you like to show on your profile? ✨',
      ),
      'error' => 
      array (
        'fa' => 'اسمت باید فقط حروف فارسی یا انگلیسی باشه — بدون فاصله، عدد یا علامت — و بین ۳ تا ۶۴ کاراکتر.',
        'en' => 'Please use only Persian or English letters — no spaces, digits, or symbols — between 3 and 64 characters.',
      ),
    ),
    'hardcoded_messages' => NULL,
    'extraction_config' => NULL,
  ),
  1 => 
  array (
    'key' => 'base_data_gender',
    'kind' => 'base_data_gender',
    'tag_type' => NULL,
    'tag_types' => 
    array (
    ),
    'assignment_type' => NULL,
    'single_question_only' => true,
    'sort_order' => 20,
    'prompts' => 
    array (
      'ask' => 
      array (
        'fa' => 'جنسیتت رو بگو (مرد، زن، یا غیر) تا بهتر بتونم کمک کنم.',
        'en' => 'How do you identify (Male, Female, or Other)?',
      ),
      'error' => 
      array (
        'fa' => 'متوجه نشدم. یکی از این‌ها رو بنویس: مرد، زن، یا غیر.',
        'en' => 'I did not catch that. Please reply with Male, Female, or Other.',
      ),
    ),
    'hardcoded_messages' => NULL,
    'extraction_config' => NULL,
  ),
  2 => 
  array (
    'key' => 'base_data_birth_date',
    'kind' => 'base_data_birth_date',
    'tag_type' => NULL,
    'tag_types' => 
    array (
    ),
    'assignment_type' => NULL,
    'single_question_only' => true,
    'sort_order' => 30,
    'prompts' => 
    array (
      'ask' => 
      array (
        'fa' => 'تاریخ تولدت چیه؟ به صورت سال-ماه-روز بنویس (مثلاً 2002-09-10).',
        'en' => 'What is your date of birth? Please send it as YYYY-MM-DD (e.g. 2002-09-10).',
      ),
      'error' => 
      array (
        'fa' => 'تاریخ تولد معتبر نیست. لطفاً به صورت سال-ماه-روز بنویس (مثلاً 2002-09-10). باید گذشته باشه و حداقل ۱۶ سال داشته باشی.',
        'en' => 'That date of birth is not valid. Please use YYYY-MM-DD (e.g. 2002-09-10). It must be in the past and you must be at least 16.',
      ),
    ),
    'hardcoded_messages' => NULL,
    'extraction_config' => NULL,
  ),
  3 => 
  array (
    'key' => 'location',
    'kind' => 'location',
    'tag_type' => NULL,
    'tag_types' => 
    array (
    ),
    'assignment_type' => NULL,
    'single_question_only' => false,
    'sort_order' => 40,
    'prompts' => 
    array (
      'ask' => 
      array (
        'fa' => 'مرسی! 😊 حالا بگو کدوم شهر زندگی می‌کنی؟ (اگه خارج از ایران هستی، کشورت رو هم بگو)',
        'en' => 'Thanks! 😊 Now tell me which city you live in (include your country if outside Iran).',
      ),
      'reask' => 
      array (
        'fa' => 'به نظر نمیاد این یک شهر واقعی باشه. لطفاً نام شهر و کشورت رو دوباره بنویس.',
        'en' => 'That does not look like a real city. Please send your city and country again.',
      ),
      'not_understood' => 
      array (
        'fa' => 'شهر رو متوجه نشدم. لطفاً نام شهر و کشورت رو بنویس (مثلاً تهران یا London, UK).',
        'en' => 'I could not understand the city. Please send your city and country (e.g. Tehran or London, UK).',
      ),
      'declined' => 
      array (
        'fa' => 'باشه! دوباره بگو کدوم شهر زندگی می‌کنی؟ (اگه خارج از ایران هستی، کشورت رو هم بگو)',
        'en' => 'No problem! Tell me again which city you live in (include your country if outside Iran).',
      ),
      'invalid' => 
      array (
        'fa' => 'نتونستم این مکان رو پیدا کنم. لطفاً دوباره شهر و کشورت رو بنویس.',
        'en' => 'I could not find that place. Please send your city and country again.',
      ),
    ),
    'hardcoded_messages' => NULL,
    'extraction_config' => NULL,
  ),
  4 => 
  array (
    'key' => 'startConversionAfterLocation',
    'kind' => 'hardcoded_message',
    'tag_type' => NULL,
    'tag_types' => 
    array (
    ),
    'assignment_type' => NULL,
    'single_question_only' => true,
    'sort_order' => 50,
    'prompts' => 
    array (
    ),
    'hardcoded_messages' => 
    array (
      0 => 
      array (
        'content_fa' => 'در ادامه میخوام یه گپ کوتاه باهم بزنیم تا بهتر بشناسمت(چت های ما رو هیچکس نمیبینه و نخواهد دید پس راحت باش🟢)

بگو باشه تا ادامه بدیم.🤗',
        'content_en' => 'Next, I want to have a short chat with you to get to know you better. No one will see our chats and will not see them, so feel free.',
      ),
    ),
    'extraction_config' => 
    array (
      'enabled' => false,
      'auto_advance' => false,
      'quick_replies' => 
      array (
        0 => 'ok',
      ),
    ),
  ),
  5 => 
  array (
    'key' => 'looking_for',
    'kind' => 'looking_for',
    'tag_type' => NULL,
    'tag_types' => 
    array (
    ),
    'assignment_type' => NULL,
    'single_question_only' => true,
    'sort_order' => 60,
    'prompts' => 
    array (
      'ask' => 
      array (
        'fa' => 'توی این اپ دنبال چی می‌گردی؟',
        'en' => 'What are you looking for in this app?',
      ),
      'error' => 
      array (
        'fa' => 'یکی از گزینه‌ها رو انتخاب کن.',
        'en' => 'Please pick one of the options.',
      ),
    ),
    'hardcoded_messages' => NULL,
    'extraction_config' => NULL,
  ),
  6 => 
  array (
    'key' => 'self_appearance',
    'kind' => 'own_tag_appearance',
    'tag_type' => NULL,
    'tag_types' => 
    array (
    ),
    'assignment_type' => 'Self',
    'single_question_only' => false,
    'sort_order' => 70,
    'prompts' => 
    array (
      'intro' => 
      array (
        'fa' => 'حالا یه کم درباره ظاهرت بگو 
فقط از گزینه‌ها انتخاب کن ✨',
        'en' => 'Now tell me a bit about how you look — just pick from the options ✨',
      ),
      'groups' => 
      array (
        'height' => 
        array (
          'ask' => 
          array (
            'fa' => 'قدت تقریباً چطوریه؟',
            'en' => 'How tall are you roughly?',
          ),
        ),
        'body_type' => 
        array (
          'ask' => 
          array (
            'fa' => 'هیکلت بیشتر شبیه کدومه؟',
            'en' => 'Which body type fits you best?',
          ),
        ),
        'skin_tone' => 
        array (
          'ask' => 
          array (
            'fa' => 'رنگ پوستت چه جوریه؟',
            'en' => 'What is your skin tone?',
          ),
        ),
        'eye_color' => 
        array (
          'ask' => 
          array (
            'fa' => 'رنگ چشمت چیه؟',
            'en' => 'What color are your eyes?',
          ),
        ),
        'hair' => 
        array (
          'ask' => 
          array (
            'fa' => 'موهات چه حالتی داره؟',
            'en' => 'How would you describe your hair?',
          ),
        ),
        'beard' => 
        array (
          'ask' => 
          array (
            'fa' => 'وضعیت ریش و صورتت چطوره؟',
            'en' => 'How about your facial hair?',
          ),
        ),
        'makeup' => 
        array (
          'ask' => 
          array (
            'fa' => 'معمولاً آرایش می‌کنی؟',
            'en' => 'Do you usually wear makeup?',
          ),
        ),
        'style' => 
        array (
          'ask' => 
          array (
            'fa' => 'استایلت بیشتر کدومه؟ (می‌تونی تا ۳ تا انتخاب کنی)',
            'en' => 'Which styles fit you? (pick up to 3)',
          ),
        ),
        'tattoo' => 
        array (
          'ask' => 
          array (
            'fa' => 'تاتو داری؟',
            'en' => 'Do you have tattoos?',
          ),
        ),
        'piercing' => 
        array (
          'ask' => 
          array (
            'fa' => 'پیرسینگ داری؟',
            'en' => 'Do you have piercings?',
          ),
        ),
      ),
      'invalid' => 
      array (
        'fa' => 'لطفاً از گزینه‌های همین سوال انتخاب کن.',
        'en' => 'Please pick from the options for this question.',
      ),
      'wrap_up' => 
      array (
        'fa' => 'عالیه، ظاهرت رو ثبت کردم 👌',
        'en' => 'Great — your look is saved 👌',
      ),
    ),
    'hardcoded_messages' => NULL,
    'extraction_config' => 
    array (
      'enabled' => true,
    ),
  ),
  7 => 
  array (
    'key' => 'self_tags_life_values',
    'kind' => 'tag_collection',
    'tag_type' => NULL,
    'tag_types' => 
    array (
      0 => 'Personality',
      1 => 'Habits',
      2 => 'Lifestyle',
      3 => 'Interests',
      4 => 'Values',
    ),
    'assignment_type' => 'Self',
    'single_question_only' => true,
    'sort_order' => 80,
    'prompts' => 
    array (
      'ask' => 
      array (
        'fa' => 'یه تصویر واقعی از خودت بده: معمولاً روزات چطور می‌گذره و آخر هفته‌ها بیشتر چیکار می‌کنی؟ خودت رو بیشتر آدم آروم و تنهایی‌دوست می‌دونی یا اجتماعی و پرانرژی؟ و توی رابطه چی برات خط قرمزه که اصلاً کنار نمیای؟',
        'en' => 'Give me a real picture of yourself: how do your days usually go, and what do you mostly do on weekends? Do you see yourself more as calm and solitude-loving, or social and energetic? And in a relationship, what is a deal-breaker you will not compromise on?',
      ),
    ),
    'hardcoded_messages' => NULL,
    'extraction_config' => 
    array (
      'enabled' => true,
      'min_required' => 1,
    ),
  ),
  8 => 
  array (
    'key' => 'desired_tags_appearance',
    'kind' => 'tag_collection',
    'tag_type' => NULL,
    'tag_types' => 
    array (
      0 => 'Appearance',
    ),
    'assignment_type' => 'Desired',
    'single_question_only' => true,
    'sort_order' => 90,
    'prompts' => 
    array (
      'ask' => 
      array (
        'fa' => 'ظاهر کسی که برات جذابه بیشتر چه جوریه؟ قد و هیکلش، موهاش، و استایلش رو یه کم توصیف کن — مثلاً اسپرت، مینیمال، کژوال، رسمی…',
        'en' => 'What does someone who attracts you usually look like? Describe their height and build, hair, and style a bit — for example sporty, minimal, casual, formal…',
      ),
    ),
    'hardcoded_messages' => NULL,
    'extraction_config' => 
    array (
      'enabled' => true,
      'min_required' => 1,
    ),
  ),
  9 => 
  array (
    'key' => 'desired_tags_preferences',
    'kind' => 'tag_collection',
    'tag_type' => NULL,
    'tag_types' => 
    array (
      0 => 'Personality',
      1 => 'Habits',
      2 => 'Lifestyle',
      3 => 'Interests',
      4 => 'Values',
    ),
    'assignment_type' => 'Desired',
    'single_question_only' => true,
    'sort_order' => 100,
    'prompts' => 
    array (
      'ask' => 
      array (
        'fa' => 'آدمی که باهاش حال می‌کنی بیشتر آروم و شنونده‌ست یا پرانرژی و اجتماعی؟ با هم بیشتر چیکار می‌کنید (سفر، خونه، ورزش، گپ عمیق…) و توی رابطه ازش چی می‌خوای که حتماً داشته باشه؟',
        'en' => 'Is the person you click with more calm and a good listener, or energetic and social? What do you mostly do together (travel, staying in, sports, deep talks…), and what must they have in a relationship?',
      ),
    ),
    'hardcoded_messages' => NULL,
    'extraction_config' => 
    array (
      'enabled' => true,
      'min_required' => 1,
    ),
  ),
  10 => 
  array (
    'key' => 'photo',
    'kind' => 'photo',
    'tag_type' => NULL,
    'tag_types' => 
    array (
    ),
    'assignment_type' => NULL,
    'single_question_only' => true,
    'sort_order' => 110,
    'prompts' => 
    array (
      'intro' => 
      array (
        'fa' => 'حالا وقت عکس پروفایله! 📸 — یکی از عکس هات رو انتخاب کن (میتونی از گالری هم انتخاب کنی) ✨',
        'en' => 'Now it\'s time for your profile picture! 📸 — Choose one of your photos (you can also choose from your gallery) ✨',
      ),
      'remind' => 
      array (
        'fa' => 'برای ادامه، لطفاً یه عکس پروفایل بفرست 📷 دکمه پیوست یا گالری پایین صفحه رو بزن',
        'en' => 'To continue, please upload a profile photo 📷 Use the attach button below — your face needs to be visible.',
      ),
      'face_ok' => 
      array (
        'fa' => 'عالیه! عکست رو گرفتم 📸✨  پروفایلت داره کامل‌تر میشه.',
        'en' => 'Great! Got your photo 📸✨ Your face is clear — your profile is coming together nicely.',
      ),
      'saved' => 
      array (
        'fa' => 'عالیه! عکست رو گرفتم و ذخیره کردم 📸✨ پروفایلت داره کامل‌تر میشه.',
        'en' => 'Great! Got your photo and saved it 📸✨ Your profile is coming together nicely.',
      ),
      'no_face' => 
      array (
        'fa' => 'متأسفانه توی این عکس چهره‌ات واضح نیست 😕 یه عکس دیگه بفرست که صورتت کامل توش باشه — نور کافی و بدون فیلتر.',
        'en' => 'I could not see your face clearly in this photo 😕 Please send another one with your face fully visible — good lighting, no heavy filters.',
      ),
    ),
    'hardcoded_messages' => NULL,
    'extraction_config' => 
    array (
      'enabled' => true,
    ),
  ),
  11 => 
  array (
    'key' => 'match_preview',
    'kind' => 'match_preview',
    'tag_type' => NULL,
    'tag_types' => 
    array (
    ),
    'assignment_type' => NULL,
    'single_question_only' => false,
    'sort_order' => 120,
    'prompts' => 
    array (
      'estimate' => 
      array (
        'fa' => 'حدود {{estimate}} نفر نزدیک چیزی که تایپته هستن و می‌تونی باهاشون دوست بشی!',
        'en' => 'About {{estimate}} people near you match what you\'re looking for — you can connect with them!',
      ),
      'samples_intro' => 
      array (
        'fa' => 'ولی برای اینکه بهتر بفهمم تایپ ات چیه یه سری نمونه بهت نشون میدم و بهم بگو کدومش تایپته (نگران نباش براشون درخواست نمیره فقط میخوام بدونم تایپ ات چیه)👇',
        'en' => 'But to better understand your typing, I\'ll show you some examples and tell me which one is your typing (don\'t worry, I won\'t ask for them, I just want to know what your typing is). 👇',
      ),
      'feedback_why' => 
      array (
        'fa' => 'از چیش خوشت نیومد؟',
        'en' => 'What didn\'t you like?',
      ),
      'followup' => 
      array (
        'fa' => 'حله. الان بهتر فهمیدم تایپ ات رو.',
        'en' => 'Thanks! This helps us find better matches for you.',
      ),
    ),
    'hardcoded_messages' => NULL,
    'extraction_config' => 
    array (
      'enabled' => true,
      'candidate_count' => 3,
    ),
  ),
  12 => 
  array (
    'key' => 'behavior_synthesis',
    'kind' => 'behavior_synthesis',
    'tag_type' => NULL,
    'tag_types' => 
    array (
    ),
    'assignment_type' => NULL,
    'single_question_only' => true,
    'sort_order' => 130,
    'prompts' => 
    array (
      'wrap_up' => 
      array (
        'fa' => 'عالیه! پروفایلت تقریباً آماده‌ست ✨ فقط یه لحظه دیگه تا همه‌چیز نهایی بشه.',
        'en' => 'Great! Your profile is almost ready ✨ Just a moment while we put the finishing touches on.',
      ),
    ),
    'hardcoded_messages' => NULL,
    'extraction_config' => NULL,
  ),
  13 => 
  array (
    'key' => 'confirm',
    'kind' => 'confirm',
    'tag_type' => NULL,
    'tag_types' => 
    array (
    ),
    'assignment_type' => NULL,
    'single_question_only' => true,
    'sort_order' => 140,
    'prompts' => 
    array (
      'followup' => 
      array (
        'fa' => 'عالیه! اگه چیزی جا مونده بگو تا پروفایلت رو کامل کنیم.',
        'en' => 'Great! Let me know if anything is missing so we can finish your profile.',
      ),
      'celebrate' => 
      array (
        'fa' => 'همه‌چیز آماده‌ست! 🎉 پروفایلت تکمیل شد — الان می‌تونی وارد اپ بشی و شروع کنی.',
        'en' => 'You are all set! 🎉 Your profile is complete — you can enter the app and get started.',
      ),
    ),
    'hardcoded_messages' => NULL,
    'extraction_config' => NULL,
  ),
);
