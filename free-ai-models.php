<?php
require_once __DIR__ . '/includes/config.php';

$page_title = 'Free AI Model Guide';
$models = [
    [
        'id' => 'audio', 'task' => 'Audio transcription', 'name' => 'Whisper Large v3 Turbo',
        'maker' => 'OpenAI', 'access' => 'Groq free tier with quotas',
        'model' => 'whisper-large-v3-turbo',
        'use' => 'Turn a Bangla voice note or meeting recording into text. Review names, numbers and technical terms before publishing.',
        'setup' => 'Create a Groq API key and submit an audio file to the speech-to-text endpoint.',
        'links' => [
            'Get a Groq API key' => 'https://console.groq.com/keys',
            'Speech-to-text setup and examples' => 'https://console.groq.com/docs/speech-to-text',
            'Model details' => 'https://console.groq.com/docs/model/whisper-large-v3-turbo',
            'Check current quotas' => 'https://console.groq.com/docs/rate-limits',
        ],
    ],
    [
        'id' => 'video', 'task' => 'Video understanding', 'name' => 'Gemini 3.5 Flash-Lite',
        'maker' => 'Google', 'access' => 'Gemini Developer API free tier with quotas',
        'model' => 'gemini-3.5-flash-lite',
        'use' => 'Summarize a training video and ask for the main topics, timestamps and three questions for learners.',
        'setup' => 'Create your own key in Google AI Studio and try a short video following the video input guide.',
        'links' => [
            'Get a Gemini API key' => 'https://aistudio.google.com/apikey',
            'Model and supported inputs' => 'https://aistudio.google.com/docs/models/gemini-3.5-flash-lite',
            'Video API setup' => 'https://ai.google.dev/gemini-api/docs/video-understanding',
            'Check current pricing' => 'https://aistudio.google.com/docs/pricing#gemini-3.5-flash-lite',
        ],
    ],
    [
        'id' => 'images', 'task' => 'Image generation and editing', 'name' => 'FLUX.2 [klein] 4B',
        'maker' => 'Black Forest Labs', 'access' => 'Apache 2.0 weights for local use',
        'model' => 'FLUX.2-klein-4B',
        'use' => 'Generate an illustration for a skills-training poster, then add the dates and Bangla copy in your design editor.',
        'setup' => 'Use the official local setup and download the model weights. Local inference uses your hardware and needs no hosted API key. Hosted APIs have their own prices.',
        'links' => [
            'Model details and hardware requirements' => 'https://bfl.ai/models/flux-2-klein',
            'Local installation and examples' => 'https://github.com/black-forest-labs/flux2',
        ],
    ],
    [
        'id' => 'bangla', 'task' => 'বাংলা সারসংক্ষেপ · Bangla summarization', 'name' => 'mT5 Multilingual XLSum',
        'maker' => 'BUET CSE NLP Group', 'access' => 'Download and run locally',
        'model' => 'csebuetnlp/mT5_multilingual_XLSum',
        'use' => 'Summarize a public Bangla news article or announcement into a short paragraph. Check the summary against the source before sharing.',
        'setup' => 'Load the model with Transformers using the Python example in its model card. Local inference needs no hosted API key.',
        'links' => [
            'Model download and Python example' => 'https://huggingface.co/csebuetnlp/mT5_multilingual_XLSum',
            'BUET NLP model catalog' => 'https://huggingface.co/csebuetnlp/models',
        ],
    ],
    [
        'id' => 'agents', 'task' => 'Agentic AI and tool calling', 'name' => 'gpt-oss-20b',
        'maker' => 'OpenAI', 'access' => 'Groq free tier with quotas or local Apache 2.0 weights',
        'model' => 'openai/gpt-oss-20b',
        'use' => 'Build an n8n assistant that reads a public FAQ through a lookup tool and drafts a reply for staff review.',
        'setup' => 'Use a Groq API key with the tool-calling guide, or self-host using the open weights.',
        'links' => [
            'Get a Groq API key' => 'https://console.groq.com/keys',
            'Tool calling setup and examples' => 'https://console.groq.com/docs/tool-use/overview',
            'OpenAI release and local weights' => 'https://openai.com/index/introducing-gpt-oss/',
            'Check current quotas' => 'https://console.groq.com/docs/rate-limits',
        ],
    ],
    [
        'id' => 'health', 'task' => 'Healthcare workflows', 'name' => 'MedGemma 1.5 4B',
        'maker' => 'Google', 'access' => 'Downloadable weights under Google’s Health AI Developer Foundations terms',
        'model' => 'google/medgemma-1.5-4b-it',
        'use' => 'Doctor workflow: turn a fictional visit note into a draft with history and follow-up items for clinician review. Patient workflow: draft a plain-language version of clinician-approved visit instructions for staff to check before sharing.',
        'setup' => 'Review and accept the model terms on Hugging Face, then run the Transformers example locally. Local inference needs no hosted API key. Use fictional data in demonstrations.',
        'links' => [
            'Download model weights and view Python examples' => 'https://huggingface.co/google/medgemma-1.5-4b-it',
            'Review intended use, limitations and evaluations' => 'https://developers.google.com/health-ai-developer-foundations/medgemma/model-card',
        ],
    ],
];
$updates = [
    'Google · Gemini API release notes' => 'https://aistudio.google.com/docs/changelog',
    'Groq · Hosted model catalog' => 'https://console.groq.com/docs/models',
    'OpenAI · Model and research announcements' => 'https://openai.com/news/research/',
    'Black Forest Labs · Model announcements' => 'https://bfl.ai/blog',
    'Google · Health AI model announcements' => 'https://developers.google.com/health-ai-developer-foundations/blog',
    'BUET CSE NLP Group · Published models' => 'https://huggingface.co/csebuetnlp/models',
];
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
include __DIR__ . '/includes/header.php';
?>
<main id="main-content" class="container py-5">
    <header class="mb-4">
        <h1>Free AI Model Guide</h1>
        <p>Six starting points for audio, video, images, Bangla summaries, AI agents and healthcare.</p>
        <p class="text-muted small">Reviewed <time datetime="2026-12-02">2 December 2026</time>. Hosted free tiers have quotas. Local models use your own hardware.</p>
    </header>
    <nav class="mb-4 d-flex flex-wrap gap-2" aria-label="Browse AI model uses">
        <a class="btn btn-sm btn-outline-success" href="#audio">Audio</a>
        <a class="btn btn-sm btn-outline-success" href="#video">Video</a>
        <a class="btn btn-sm btn-outline-success" href="#images">Images</a>
        <a class="btn btn-sm btn-outline-success" href="#bangla">Bangla summaries</a>
        <a class="btn btn-sm btn-outline-success" href="#agents">Agentic AI</a>
        <a class="btn btn-sm btn-outline-success" href="#health">Healthcare</a>
        <a class="btn btn-sm btn-outline-success" href="#model-updates">Model updates</a>
    </nav>

    <div class="row g-3">
        <?php foreach ($models as $model): ?>
            <article class="col-12 col-lg-6" id="<?= $escape($model['id']) ?>">
                <div class="card h-100 shadow-sm">
                    <div class="card-body p-4">
                        <p class="mb-1 text-success fw-semibold"><?= $escape($model['task']) ?></p>
                        <h2 class="h4 mb-2"><?= $escape($model['name']) ?></h2>
                        <p class="mb-2"><strong>Developed by</strong> <?= $escape($model['maker']) ?></p>
                        <p class="mb-2"><strong>Access</strong> <?= $escape($model['access']) ?></p>
                        <p class="mb-3"><code><?= $escape($model['model']) ?></code></p>
                        <p><strong>Try it for this task.</strong> <?= $escape($model['use']) ?></p>
                        <p><strong>Getting started.</strong> <?= $escape($model['setup']) ?></p>
                        <?php if ($model['id'] === 'health'): ?>
                            <p class="small text-muted">Keep patient records out of public demos and unapproved services. A qualified clinician must review any patient-facing draft and make decisions about diagnosis, triage and treatment.</p>
                        <?php endif; ?>
                        <ul class="mb-0">
                            <?php foreach ($model['links'] as $label => $url): ?>
                                <li><a href="<?= $escape($url) ?>"><?= $escape($label) ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <section id="model-updates" class="mt-5" aria-labelledby="updates-heading">
        <h2 id="updates-heading">Latest model releases and provider updates</h2>
        <p>Use the official sources for new releases, availability and pricing changes.</p>
        <ul>
            <?php foreach ($updates as $label => $url): ?>
                <li><a href="<?= $escape($url) ?>"><?= $escape($label) ?></a></li>
            <?php endforeach; ?>
        </ul>
        <p class="small text-muted">Keep API keys in your server or n8n credential store. Use public or sample files when testing hosted services.</p>
    </section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
