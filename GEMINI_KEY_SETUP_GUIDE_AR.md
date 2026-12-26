# دليل إعداد مفتاح Gemini في المشروع الحالي

## ما الذي عولج فعلياً في الكود؟

المشكلة لم تكن غياب مفتاح فقط، بل كانت **عدم تطابق عقد الإعداد مع الكود**. خدمة `AiAssistantService` في المشروع ترسل طلباً بصيغة Gemini إلى `generateContent` وتستخدم رأس `x-goog-api-key`، بينما كان `config/services.php` يقرأ متغيرات `AI_*` ويضع عنوان OpenRouter ونموذج Llama افتراضياً. لذلك فإن وضع مفتاح صحيح في `AI_API_KEY` لا يجعل المستشار يعمل؛ إذ ينشئ التطبيق URL وبنية طلب خاصة بـ Gemini ضد مزود آخر.

تم توحيد الإعداد في `config/services.php` حول Gemini فقط:

| المتغير | القيمة / الغرض | مكان الاستخدام |
|---|---|---|
| `GEMINI_API_KEY` | **سر الخادم** الذي يثبت طلبات Gemini | `AiAssistantService` عبر `services.ai.key` |
| `GEMINI_BASE_URL` | `https://generativelanguage.googleapis.com` | بناء endpoint في `AiAssistantService` |
| `GEMINI_MODEL` | `gemini-3.7-flash` افتراضياً | جزء model في endpoint |

> لا تضع `GEMINI_API_KEY` في أي ملف React، ولا في متغير يبدأ بـ `VITE_`، ولا في Git، ولا ترسله في أي رسالة. مفاتيح المتصفح يمكن استخراجها من حزمة JavaScript، بينما استدعاء Gemini في هذا المشروع يتم من Laravel على الخادم فقط.[1]

## المفاتيح الموجودة في المشروع: ما الذي تحتاجه الآن فعلياً؟

فحص الاستدعاءات الفعلية يبيّن أن المفتاح الخاص المطلوب لتشغيل الميزة الحالية هو مفتاح Gemini فقط. بعض الإدخالات الأخرى موجودة في ملف Laravel الافتراضي، لكنها لا تُستهلك من كود المشروع الحالي.

| الإدخال | نوعه | هل يحتاج إلى قيمة الآن؟ | ملاحظة عملية |
|---|---|---:|---|
| `GEMINI_API_KEY` | **سر خادم** | نعم، عند تفعيل المستشار الذكي | هذا هو المفتاح الذي عولج عقده. |
| `VITE_WEBSOCKETS_KEY` | معرّف عام للمتصفح، ليس سراً | فقط عند تشغيل البث اللحظي | لا تضع Pusher/Reverb secret في React. الإعداد الخلفي للبث غير موجود ضمن الملفات الحالية. |
| `POSTMARK_API_KEY` | سر خدمة بريد | لا | موجود في config فقط ولا يوجد استدعاء حالي له. |
| `RESEND_API_KEY` | سر خدمة بريد | لا | موجود في config فقط ولا يوجد استدعاء حالي له. |
| `AWS_ACCESS_KEY_ID` و`AWS_SECRET_ACCESS_KEY` | أسرار تخزين/سحابة | لا | لا توجد خدمة S3 مستخدمة في الكود الحالي. |
| `SLACK_BOT_USER_OAUTH_TOKEN` | سر تكامل | لا | لا يوجد استدعاء Slack حالي. |
| `AI_API_KEY` و`AI_BASE_URL` و`AI_MODEL` | إعدادات قديمة متعارضة | لا | لا تستخدمها بعد هذا الإصلاح. |

## الخطوات التفصيلية للحصول على مفتاح Gemini

### 1. استخدم مشروع Google منفصلاً للبيئة

افتح صفحة مفاتيح [Google AI Studio](https://aistudio.google.com/apikey)، وسجّل الدخول بحساب Google المصرح له. إذا كان لديك مشروع Google Cloud خاص بالشركة، افتحه من **Dashboard → Projects → Import projects** ثم اختر المشروع؛ وإلا يمكنك إنشاء مشروع جديد مخصص لهذا التطبيق. كل مفتاح Gemini مرتبط بمشروع Google Cloud، وبالتالي بالفوترة والحصص والصلاحيات.[1]

أنشئ مشروعاً مستقلاً لكل بيئة ذات حساسية مختلفة، على الأقل `staging` و`production`. لا تستخدم المفتاح الشخصي أو مفتاح بيئة التجارب في الإنتاج.

### 2. أنشئ مفتاحاً جديداً

من صفحة **API Keys** في AI Studio:

1. اختر مشروع `production` الصحيح.
2. اضغط **Create API key**.
3. انسخ المفتاح عند عرضه لأول مرة.
4. خزّنه فوراً في مدير أسرار أو vault داخلي؛ لا تلصقه في تذكرة، أو بريد، أو مستودع، أو محادثة.

تذكر وثائق Google أن المفاتيح الجديدة من AI Studio تُنشأ كمفاتيح authorization، وهي الخيار الموصى به. إذا كان لديك مفتاح standard قديم، أنشئ مفتاحاً جديداً أو طبّق تقييد Gemini عليه قبل سبتمبر 2026 لتجنب انقطاع الخدمة.[1]

إذا لم يظهر زر الإنشاء، اطلب من مسؤول مشروع Google Cloud صلاحيات إنشاء المفاتيح وتمكين الخدمة. توثّق Google صلاحيات مثل `apikeys.keys.create` و`serviceusage.services.enable` و`iam.serviceAccountApiKeyBindings.create` لهذا المسار.[1]

### 3. قيّد المفتاح وراقب الاستهلاك

في AI Studio، ابحث عن المفاتيح الموسومة **Unrestricted** ثم اختر **Add restrictions → Restrict to Gemini API only**. لا تشارك مفتاح Gemini نفسه مع Google APIs أخرى. للمفاتيح القياسية القديمة التي تحتاج قيوداً أوسع، استخدم صفحة [Google Cloud Credentials](https://console.cloud.google.com/apis/credentials) وحدد قيود التطبيق المناسبة، مثل عنوان IP العام للخادم عند توفره.[1]

فعّل تنبيهات الفوترة والاستخدام داخل مشروع Google Cloud. تنصح Google بالتعامل مع المفتاح ككلمة مرور لأن إساءة استخدامه قد تستهلك الحصص والفوترة.[1]

### 4. ضع المفتاح في بيئة Laravel، لا في الكود

انسخ الملف المرفق `.env.ai.example` أو أضف الأسطر التالية إلى ملف `.env` الموجود في **جذر Laravel**، لا داخل `frontend` ولا داخل `config/services.php`:

```dotenv
GEMINI_API_KEY=ضع_المفتاح_الحقيقي_هنا
GEMINI_BASE_URL=https://generativelanguage.googleapis.com
GEMINI_MODEL=gemini-3.7-flash
```

يجب أن يبقى `GEMINI_API_KEY` فارغاً في ملفات القوالب، وأن يكون ملف `.env` ضمن `.gitignore`. في الإنتاج، لا تكتب المفتاح في ملف على القرص إن كانت منصة الاستضافة توفر Secret/Environment Variables: أنشئ secret باسم `GEMINI_API_KEY` من لوحة الاستضافة ثم أعد نشر خدمة Laravel.

### 5. حدّث Laravel بعد تغيير البيئة

بعد حفظ المتغيرات أو بعد نشر secrets، نفّذ من جذر Laravel:

```bash
php artisan optimize:clear
php artisan config:cache
```

الأمر الأول يزيل config cache القديمة، والثاني يبني cache جديداً من قيم البيئة. لا تطبع قيمة المفتاح في الطرفية للتحقق. للتحقق الوظيفي، سجّل الدخول إلى التطبيق وأنشئ محادثة ثم أرسل سؤالاً قصيراً؛ نجاح استجابة المستشار يثبت تحميل السر دون كشفه.

### 6. اختبر دون مفتاح حقيقي في CI

الاختبار الجديد `tests/Feature/GeminiConfigurationContractTest.php` يستخدم `Http::fake()` ومفتاحاً اختبارياً `test-key` فقط. وهو يثبت أن الخدمة تبني هذا العقد:

```text
POST https://generativelanguage.googleapis.com/v1beta/models/gemini-3.7-flash:generateContent
Header: x-goog-api-key: <server-secret>
```

لذلك يمكن تشغيل الاختبارات في CI بلا مفتاح Gemini فعلي وبلا تكلفة أو طلبات خارجية.

## تدوير المفتاح عند الشك في تسربه

إذا ظهر المفتاح في Git أو سجل أو لقطة شاشة أو تم إرساله بالخطأ، اتبع هذا الترتيب لتجنب توقف الخدمة:

1. أنشئ مفتاح Gemini جديداً في AI Studio.
2. حدّث secret في منصة الاستضافة أو `GEMINI_API_KEY` في البيئة الآمنة.
3. أعد نشر التطبيق ثم تحقق من إجابة المستشار.
4. عطّل أو احذف المفتاح القديم.
5. راجع usage والفوترة وسجلات الوصول لمعرفة أي استعمال غير مصرح به.

هذا هو التسلسل الذي توصي به Google عند الاشتباه في تسرب المفتاح.[1]

## نتيجة التحقق بعد الإصلاح

تم تشغيل اختبار عقد Gemini واختبار وضع AI غير المهيأ بدون أسرار حقيقية: **4 اختبارات ناجحة و10 assertions**. كما اجتاز `config/services.php` الفحص النحوي وفحص Pint للملفات المعدلة.

## المراجع

[1]: https://ai.google.dev/gemini-api/docs/api-key "Using Gemini API keys — Google AI for Developers"
[2]: https://ai.google.dev/gemini-api/docs/models "Gemini API models — Google AI for Developers"
