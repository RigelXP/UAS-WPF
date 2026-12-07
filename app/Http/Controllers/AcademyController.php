<?php

namespace App\Http\Controllers;

use App\Data\LaravelWebCurriculum;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AcademyController extends Controller
{
    private const DEMO_ACCOUNTS = [
        'pelajar@aula.id' => ['name' => 'Nadia Pelajar', 'password' => 'belajar123', 'role' => 'user'],
        'admin@aula.id' => ['name' => 'Aula Admin', 'password' => 'admin123', 'role' => 'admin'],
    ];

    /** Shared catalog for admin-authored courses; learner enrollment stays session based in this demo. */
    private function customMaterials(bool $includeDrafts = false): array
    {
        $disk = Storage::disk('local');
        if (!$disk->exists('materials.json') && config('filesystems.default') !== 'local') {
            $disk = Storage::disk(config('filesystems.default'));
        }
        if (!$disk->exists('materials.json')) return [];
        $items = json_decode($disk->get('materials.json'), true);
        if (!is_array($items)) return [];
        foreach ($items as &$item) {
            foreach (array_keys($item['custom_stages'] ?? []) as $stageIndex) {
                $stage = $item['custom_stages'][$stageIndex];
                if (!isset($stage['resources']) && isset($stage['videos'])) {
                    $reference = $this->coursePdf(['id' => $item['id'] ?? '', 'type' => $item['type'] ?? 'academic', 'grade' => $item['grade'] ?? null]);
                    $stage['resources'] = array_map(fn ($old) => [
                        'title' => $old['title'] ?? 'Materi PDF',
                        'url' => str_ends_with(strtolower((string) parse_url($old['url'] ?? '', PHP_URL_PATH)), '.pdf') ? $old['url'] : $reference,
                        'path' => null, 'provider' => 'Materi PDF',
                        'content' => $old['content'] ?? '',
                    ], $stage['videos']);
                    unset($stage['videos']);
                }
                $item['custom_stages'][$stageIndex] = $stage;
            }
        }
        unset($item);
        return array_values(array_filter($items, fn ($item) => $includeDrafts || ($item['status'] ?? '') === 'published'));
    }

    private function saveCustomMaterial(array $material): void
    {
        $items = $this->customMaterials(true);
        $found = false;
        foreach ($items as $index => $item) if ($item['id'] === $material['id']) { $items[$index] = $material; $found = true; break; }
        if (!$found) $items[] = $material;
        $saved = Storage::disk('local')->put('materials.json', json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if (!$saved) throw new \RuntimeException('Draf materi tidak dapat disimpan ke penyimpanan lokal.');
    }

    private function materialFormData(Request $request, ?array $existing = null): array
    {
        $uploadFailure = null;
        $uploadErrors = $_FILES['stages']['error'] ?? [];
        array_walk_recursive($uploadErrors, function ($error) use (&$uploadFailure): void {
            $error = (int) $error;
            if ($error !== UPLOAD_ERR_OK && $error !== UPLOAD_ERR_NO_FILE) $uploadFailure = $error;
        });
        if ($uploadFailure !== null) {
            $message = match ($uploadFailure) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'PDF melebihi batas unggah server. Hentikan server lama lalu jalankan start-demo.bat agar batas 25 MB aktif, kemudian unggah ulang.',
                UPLOAD_ERR_PARTIAL => 'Unggahan PDF terputus sebelum selesai. Coba unggah kembali.',
                UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Server tidak dapat menyimpan file sementara. Periksa konfigurasi folder sementara dan ruang penyimpanan.',
                default => 'PDF gagal diunggah. Coba pilih berkas lain dan unggah kembali.',
            };
            throw ValidationException::withMessages(['stages' => $message]);
        }
        $request->validate([
            'stages.*.resources.*.pdf' => ['nullable', 'file', 'mimes:pdf', 'max:25600'],
            'stages.*.resources.*.url' => ['nullable', 'url', 'max:2048'],
        ]);
        $base = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:100'],
            'audience' => ['required', 'in:SD,SMP,SMA,NON-AKADEMIK'],
            'category' => ['nullable', 'string', 'max:60'],
            'price' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'description' => ['required', 'string', 'min:10', 'max:500'],
        ]);
        $stages = [];
        $isPublishing = $request->input('action') === 'publish';
        if (!trim((string) $request->input('stages.0.title', ''))) {
            throw ValidationException::withMessages(['stages' => 'Stage 1 wajib diberi nama. Stage 2–5 boleh dikosongkan.']);
        }
        foreach ((array) $request->input('stages', []) as $si => $stage) {
            $stage = (array) $stage;
            $stageTitle = trim((string) ($stage['title'] ?? ''));
            if ($stageTitle === '') continue;
            $stageSummary = trim((string) ($stage['summary'] ?? ''));
            if ($stageSummary === '' && $isPublishing) throw ValidationException::withMessages(['stages' => 'Stage yang diterbitkan perlu memiliki deskripsi singkat.']);
            $resources = [];
            foreach ((array) ($stage['resources'] ?? []) as $ri => $resource) {
                $resource = (array) $resource;
                $resourceTitle = trim((string) ($resource['title'] ?? ''));
                $url = trim((string) ($resource['url'] ?? ''));
                $file = $request->file("stages.{$si}.resources.{$ri}.pdf");
                $oldResource = $existing['custom_stages'][$si]['resources'][$ri] ?? null;
                $resourceDescription = trim((string) ($resource['description'] ?? ''));
                $hasExistingFile = !empty($oldResource['path']);
                if ($resourceTitle === '' && !$file && $url === '' && $resourceDescription === '' && !$hasExistingFile) continue;
                if ($resourceTitle === '') {
                    $resourceTitle = $file
                        ? pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)
                        : ($oldResource['title'] ?? ($url !== '' ? pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_FILENAME) : 'Materi PDF '.((int) $ri + 1)));
                    $resourceTitle = trim($resourceTitle) ?: 'Materi PDF '.((int) $ri + 1);
                }
                $path = $file ? $file->store('course-pdfs', 'local') : ($oldResource['path'] ?? null);
                if ($file && !$path) throw new \RuntimeException('File PDF gagal disimpan. Coba gunakan berkas yang lebih kecil atau periksa ruang penyimpanan.');
                $isPdfUrl = $url !== '' && strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION)) === 'pdf';
                if ($url !== '' && !$isPdfUrl) throw ValidationException::withMessages(['stages' => 'Tautan materi harus menuju berkas PDF (.pdf).']);
                if (!$path && !$isPdfUrl && $isPublishing) throw ValidationException::withMessages(['stages' => 'Setiap substage yang diterbitkan perlu memiliki unggahan PDF atau tautan PDF langsung.']);
                if (mb_strlen($resourceTitle) > 120 || mb_strlen($resourceDescription) > 1000) throw ValidationException::withMessages(['stages' => 'Judul PDF maksimal 120 karakter dan deskripsinya maksimal 1.000 karakter.']);
                $resources[] = ['title' => $resourceTitle, 'url' => $isPdfUrl ? $url : null, 'path' => $path, 'provider' => 'Materi PDF', 'content' => $resourceDescription];
            }
            if (count($resources) < 1 && $isPublishing) throw ValidationException::withMessages(['stages' => 'Stage yang diterbitkan perlu memiliki sedikitnya satu materi PDF.']);
            if (mb_strlen($stageTitle) > 100 || mb_strlen($stageSummary) > 400 || count($resources) > 5) throw ValidationException::withMessages(['stages' => 'Judul, deskripsi, atau jumlah PDF melebihi batas.']);
            $stages[] = ['title' => $stageTitle, 'summary' => $stageSummary, 'resources' => $resources];
        }
        if (count($stages) < 1) throw ValidationException::withMessages(['stages' => 'Isi Stage 1 terlebih dahulu. Stage 2–5 opsional dan dapat ditambahkan nanti.']);
        if (count($stages) > 5) throw ValidationException::withMessages(['stages' => 'Maksimal lima stage per materi.']);
        $id = $existing['id'] ?? ('materi-'.Str::slug($base['title']).'-'.Str::lower(Str::random(5)));
        return [
            'id' => $id, 'title' => $base['title'], 'audience' => $base['audience'],
            'type' => $base['audience'] === 'NON-AKADEMIK' ? 'independent' : 'academic',
            'grade' => in_array($base['audience'], ['SD','SMP','SMA'], true) ? $base['audience'] : null,
            'category' => trim($base['category'] ?? '') ?: ($base['audience'] === 'NON-AKADEMIK' ? 'Non-akademik' : 'Akademik · '.$base['audience']),
            'level' => $base['audience'] === 'NON-AKADEMIK' ? 'Non-akademik' : $base['audience'],
            'price' => $base['audience'] === 'NON-AKADEMIK' ? max(0, (int) ($base['price'] ?? 0)) : 0,
            'description' => $base['description'], 'lessons' => count($stages), 'hours' => max(1, count($stages) * 2),
            'rating' => '5.0', 'symbol' => '✦', 'color' => 'blue', 'custom_stages' => $stages,
            'status' => $request->input('action') === 'publish' ? 'published' : 'draft',
        ];
    }

    private function adminOnly(Request $request): ?RedirectResponse
    {
        if (!$this->signedIn($request)) return redirect()->route('login')->with('notice', 'Masuk dengan akun admin untuk mengelola materi.');
        if ($this->signedIn($request)['role'] !== 'admin') return redirect()->route('home');
        return null;
    }

    private function notify(string $recipientEmail, string $type, string $title, string $message, ?string $courseId = null): void
    {
        DB::table('app_notifications')->insert([
            'recipient_email' => strtolower($recipientEmail), 'type' => $type, 'title' => $title,
            'message' => $message, 'course_id' => $courseId, 'created_at' => now(), 'read_at' => null,
        ]);
    }

    private function notifyUsersAboutMaterial(array $material): void
    {
        $users = DB::table('users')->where('role', 'user')->get(['email', 'learner_type']);
        foreach ($users as $user) {
            $eligible = $material['audience'] === 'NON-AKADEMIK'
                ? in_array($user->learner_type, ['NON-AKADEMIK', 'Independen'], true)
                : in_array($user->learner_type, [$material['grade'], 'NON-AKADEMIK', 'Independen'], true);
            if ($eligible) $this->notify($user->email, 'material', 'Materi baru tersedia', $material['title'].' kini tersedia di katalog. Lihat stage gratis atau buka akses materi.', $material['id']);
        }
    }

    private function academicCourses(): array
    {
        $subjects = [
            'SD' => [
                ['id' => 'matematika', 'title' => 'Matematika', 'symbol' => '∑', 'color' => 'moss', 'intro' => 'https://www.khanacademy.org/math/cc-2nd-grade-math'],
                ['id' => 'bahasa', 'title' => 'Bahasa Indonesia', 'symbol' => 'Aa', 'color' => 'gold', 'intro' => 'https://www.youtube.com/results?search_query=bahasa+indonesia+sekolah+dasar+materi'],
                ['id' => 'ipas', 'title' => 'IPAS: Alam & Masyarakat', 'symbol' => '❧', 'color' => 'sage', 'intro' => 'https://www.khanacademy.org/science/early-science'],
                ['id' => 'english', 'title' => 'Bahasa Inggris', 'symbol' => 'A+', 'color' => 'blue', 'intro' => 'https://www.khanacademy.org/college-careers-more/learnstorm-growth-mindset-activities-us/elementary-school-english-us'],
                ['id' => 'seni', 'title' => 'Seni & Kreativitas', 'symbol' => '✳', 'color' => 'plum', 'intro' => 'https://www.youtube.com/results?search_query=seni+rupa+sekolah+dasar+pengantar'],
            ],
            'SMP' => [
                ['id' => 'matematika', 'title' => 'Matematika', 'symbol' => '∑', 'color' => 'moss', 'intro' => 'https://www.khanacademy.org/math/cc-seventh-grade-math'],
                ['id' => 'bahasa', 'title' => 'Bahasa Indonesia', 'symbol' => 'Aa', 'color' => 'gold', 'intro' => 'https://www.youtube.com/results?search_query=bahasa+indonesia+SMP+materi+pengantar'],
                ['id' => 'ipa', 'title' => 'IPA: Fisika, Kimia & Biologi', 'symbol' => '⚗', 'color' => 'sage', 'intro' => 'https://www.khanacademy.org/science/ms-physics'],
                ['id' => 'ips', 'title' => 'IPS: Sejarah & Masyarakat', 'symbol' => '⌂', 'color' => 'rust', 'intro' => 'https://www.youtube.com/results?search_query=ilmu+pengetahuan+sosial+SMP+pengantar'],
                ['id' => 'english', 'title' => 'Bahasa Inggris', 'symbol' => 'A+', 'color' => 'blue', 'intro' => 'https://www.youtube.com/results?search_query=english+for+junior+high+school+lesson'],
            ],
            'SMA' => [
                ['id' => 'matematika', 'title' => 'Matematika & Kalkulus', 'symbol' => '∑', 'color' => 'moss', 'intro' => 'https://www.khanacademy.org/v/derivative-as-a-concept'],
                ['id' => 'fisika', 'title' => 'Fisika', 'symbol' => '⌁', 'color' => 'rust', 'intro' => 'https://www.khanacademy.org/science/ap-physics-1/ap-one-dimensional-motion/modal/v/introduction-to-physics'],
                ['id' => 'kimia', 'title' => 'Kimia', 'symbol' => '⚗', 'color' => 'plum', 'intro' => 'https://www.khanacademy.org/science/chemistry/atomic-structure-and-properties/introduction-to-the-atom/v/introduction-to-chemistry'],
                ['id' => 'biologi', 'title' => 'Biologi', 'symbol' => '❧', 'color' => 'sage', 'intro' => 'https://www.khanacademy.org/v/overview-of-biology'],
                ['id' => 'sejarah', 'title' => 'Sejarah Dunia', 'symbol' => '⌂', 'color' => 'gold', 'intro' => 'https://www.khanacademy.org/humanities/whp-origins/x23c41635548726c4:origins-of-history/x23c41635548726c4:history-stories-1-1/v/meet-oer-project-world-history'],
                ['id' => 'ekonomi', 'title' => 'Ekonomi', 'symbol' => '↗', 'color' => 'blue', 'intro' => 'https://www.khanacademy.org/economics-finance-domain/microeconomics/supply-demand-equilibrium/economics-introduction/v/introduction-to-economics'],
                ['id' => 'bahasa', 'title' => 'Bahasa Indonesia', 'symbol' => 'Aa', 'color' => 'gold', 'intro' => 'https://www.youtube.com/results?search_query=bahasa+indonesia+SMA+materi+pengantar'],
            ],
        ];
        $courses = [];
        foreach ($subjects as $grade => $items) {
            foreach ($items as $item) {
                $courses[] = [
                    'id' => strtolower($grade).'-'.$item['id'], 'subject' => $item['id'], 'type' => 'academic', 'grade' => $grade,
                    'title' => $item['title'], 'category' => 'Akademik · '.$grade, 'level' => $grade,
                    'lessons' => 5, 'hours' => 10, 'price' => 0, 'rating' => '4.9', 'color' => $item['color'], 'symbol' => $item['symbol'],
                    'description' => 'Pelajari '.$item['title'].' dari fondasi yang kuat melalui lima stage materi bertahap.',
                    'pdf_url' => $this->coursePdf(['id' => strtolower($grade).'-'.$item['id'], 'type' => 'academic', 'grade' => $grade]),
                ];
            }
        }
        return array_merge($courses, array_values(array_filter($this->customMaterials(), fn ($item) => ($item['type'] ?? '') === 'academic')));
    }

    private function independentCourses(): array
    {
        $items = [
            ['id' => 'laravel-web', 'title' => 'Laravel Web Development', 'category' => 'Pengembangan Web', 'symbol' => '</>', 'color' => 'blue', 'price' => 249000, 'query' => 'Laravel 12 web development routing blade eloquent tutorial', 'lessons' => 7, 'hours' => 16, 'description' => 'Bangun aplikasi web Laravel dari routing dan Blade hingga Eloquent, autentikasi, relasi, serta seeder. Jalur ini mengecualikan materi API.'],
            ['id' => 'fitness', 'title' => 'Fitness & Kesehatan Umum', 'category' => 'Kesehatan', 'symbol' => '♧', 'color' => 'sage', 'price' => 149000, 'query' => 'beginner fitness health basics course'],
            ['id' => 'barbertology', 'title' => 'Barbertology: Seni Mencukur', 'category' => 'Keahlian praktis', 'symbol' => '✂', 'color' => 'rust', 'price' => 179000, 'query' => 'barbering fundamentals haircut tutorial beginner'],
            ['id' => 'content-creation', 'title' => 'Content Creation Studio', 'category' => 'Kreator', 'symbol' => '◉', 'color' => 'plum', 'price' => 169000, 'query' => 'content creation fundamentals storytelling video'],
            ['id' => 'wirausaha', 'title' => 'Wirausaha Muda', 'category' => 'Bisnis', 'symbol' => '↗', 'color' => 'gold', 'price' => 189000, 'query' => 'entrepreneurship basics young entrepreneurs course'],
            ['id' => 'personal-finance', 'title' => 'Uang & Keuangan Pribadi', 'category' => 'Keterampilan hidup', 'symbol' => '¤', 'color' => 'blue', 'price' => 139000, 'query' => 'personal finance basics budgeting beginner'],
            ['id' => 'public-speaking', 'title' => 'Public Speaking & Percaya Diri', 'category' => 'Komunikasi', 'symbol' => '✧', 'color' => 'moss', 'price' => 159000, 'query' => 'public speaking fundamentals beginner course'],
        ];
        foreach ($items as &$item) {
            $item += ['type' => 'independent', 'grade' => null, 'level' => 'Non-akademik', 'lessons' => 5, 'hours' => 8, 'rating' => '4.8', 'description' => 'Keterampilan praktis yang bisa langsung dicoba dalam kehidupan dan karya sehari-hari.', 'pdf_url' => $this->coursePdf($item + ['type' => 'independent'])];
        }
        return array_merge($items, array_values(array_filter($this->customMaterials(), fn ($item) => ($item['type'] ?? '') === 'independent')));
    }

    private function pdf(string $title, string $url, string $provider = 'Materi PDF'): array
    {
        $extension = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        return ['title' => $title, 'url' => $url, 'provider' => $extension === 'pdf' ? $provider : 'Sumber belajar · PDF tersedia'];
    }

    private function coursePdf(array $course): string
    {
        $id = $course['id'];
        $known = [
            'sd-matematika' => 'https://repositori.kemendikdasmen.go.id/35863/1/Matematika-BS-KLS-IV.pdf',
            'sd-bahasa' => 'https://repositori.kemendikdasmen.go.id/35911/1/Bahasa_Indonesia_BS_KLS_IV_Rev.pdf',
            'sd-ipas' => 'https://repositori.kemendikdasmen.go.id/35919/1/IPAS_BS_KLS_IV_Rev.pdf',
            'sd-english' => 'https://repositori.kemendikdasmen.go.id/35870/1/Inggris_FN_BS_KLS_IV.pdf',
            'sd-seni' => 'https://repositori.kemendikdasmen.go.id/35939/1/Seni_Rupa_BG_KLS_IV_Rev.pdf',
            'smp-matematika' => 'https://repositori.kemendikdasmen.go.id/35884/1/Matematika-BS-KLS-VII.pdf',
            'smp-ipa' => 'https://repositori.kemendikdasmen.go.id/35928/1/IPA_BS_KLS_VII_Rev.pdf',
            'smp-bahasa' => 'https://repositori.kemendikdasmen.go.id/35923/1/Bahasa_Indonesia_BS_KLS_VII_Rev.pdf',
            'smp-english' => 'https://repositori.kemendikdasmen.go.id/6907/1/buku%20siswa%20bahasa%20inggris.pdf',
            'smp-ips' => 'https://repositori.kemendikdasmen.go.id/35930/1/IPS_BS_KLS_VII_Rev.pdf',
            'sma-ekonomi' => 'https://repositori.kemendikdasmen.go.id/36253/1/IPS_BS_KLS_X_Rev.pdf',
            'sma-sejarah' => 'https://repositori.kemendikdasmen.go.id/36253/1/IPS_BS_KLS_X_Rev.pdf',
            'sma-matematika' => 'https://static.sc.cloudapp.web.id/content/pdf/bukuteks/kurikulum21/Matematika_BS_KLS_X_Rev.pdf',
            'sma-bahasa' => 'https://repositori.kemendikdasmen.go.id/36148/1/Bahasa_Indonesia_BS_KLS_X_Rev.pdf',
            'sma-fisika' => 'https://repositori.kemendikdasmen.go.id/36246/1/IPA_BS_KLS_X_Rev.pdf',
            'sma-kimia' => 'https://repositori.kemendikdasmen.go.id/36246/1/IPA_BS_KLS_X_Rev.pdf',
            'sma-biologi' => 'https://repositori.kemendikdasmen.go.id/36246/1/IPA_BS_KLS_X_Rev.pdf',
        ];
        if (isset($known[$id])) return $known[$id];
        return match ($course['type'] ?? '') {
            'independent' => match ($id) {
                'fitness' => 'https://www.who.int/publications/i/item/9789240015128',
                'barbertology' => 'https://www.in.gov/pla/files/SBCBE-7.1.2024-EDITION-NEW.pdf',
                'content-creation' => 'https://zenodo.org/records/5721799/files/D4.1_Step-by-step_guide_for_creating_video.pdf',
                'personal-finance' => 'https://files.consumerfinance.gov/f/documents/cfpb_your-money-your-goals_financial-empowerment_toolkit.pdf',
                'wirausaha' => 'https://openstax.org/books/entrepreneurship/pages/1-introduction',
                'laravel-web' => 'https://github.com/mnishihan/laravel-docs-in-pdf',
                default => 'https://www.pugetsound.edu/index.php/speech-resources-students',
            },
            'academic' => match ($course['grade'] ?? '') {
                'SD' => $known['sd-matematika'],
                'SMP' => $known['smp-ipa'],
                default => $known['sma-bahasa'],
            },
            default => 'https://openstax.org/books/entrepreneurship/pages/1-introduction',
        };
    }

    private function stagesForCourse(array $course): array
    {
        if (!empty($course['custom_stages'])) return $course['custom_stages'];
        if ($course['id'] === 'laravel-web') {
            return array_map(function (array $module): array {
                return [
                    'title' => $module['title'],
                    'summary' => $module['summary'],
                    'resources' => array_map(function (array $lesson): array {
                        return $this->pdf(
                            $lesson['title'],
                            'https://github.com/mnishihan/laravel-docs-in-pdf',
                            'PDF rujukan'
                        ) + [
                            'content' => $lesson['content'],
                            'example' => $lesson['example'],
                            'practice' => $lesson['practice'],
                        ];
                    }, $module['videos']),
                ];
            }, LaravelWebCurriculum::modules());
        }

        $subject = $course['title'];
        $stages = [
            ['title' => 'Stage 1 · Introduction & ilmu awal', 'summary' => 'Kenali gambaran besar, istilah, dan pertanyaan dasar. Stage ini gratis.', 'resources' => [
                $this->pdf('Introduction: '.$subject, $course['pdf_url'] ?? $this->coursePdf($course), 'PDF pengantar'),
                $this->pdf('Ilmu awal: '.$subject, $course['pdf_url'] ?? $this->coursePdf($course), 'PDF materi dasar'),
            ]],
            ['title' => 'Stage 2 · Konsep inti', 'summary' => 'Urai ide utama menjadi bagian-bagian yang mudah dipahami.', 'resources' => [
                $this->pdf('Konsep utama: '.$subject, $course['pdf_url'] ?? $this->coursePdf($course), 'PDF materi'),
                $this->pdf('Istilah dan cara kerja: '.$subject, $course['pdf_url'] ?? $this->coursePdf($course), 'PDF materi'),
            ]],
            ['title' => 'Stage 3 · Contoh & latihan terpandu', 'summary' => 'Ikuti contoh nyata, lalu coba langkah penyelesaiannya.', 'resources' => [
                $this->pdf('Contoh terpandu: '.$subject, $course['pdf_url'] ?? $this->coursePdf($course), 'PDF contoh'),
                $this->pdf('Latihan konsep: '.$subject, $course['pdf_url'] ?? $this->coursePdf($course), 'PDF latihan'),
            ]],
            ['title' => 'Stage 4 · Aplikasi dalam kehidupan', 'summary' => 'Hubungkan materi dengan situasi di sekitar dan proyek kecil.', 'resources' => [
                $this->pdf('Aplikasi sehari-hari: '.$subject, $course['pdf_url'] ?? $this->coursePdf($course), 'PDF aplikasi'),
                $this->pdf('Eksperimen atau studi kasus: '.$subject, $course['pdf_url'] ?? $this->coursePdf($course), 'PDF praktik'),
            ]],
            ['title' => 'Stage 5 · Pendalaman & evaluasi', 'summary' => 'Perluas pemahaman dan uji kembali konsep yang sudah dipelajari.', 'resources' => [
                $this->pdf('Pendalaman: '.$subject, $course['pdf_url'] ?? $this->coursePdf($course), 'PDF pendalaman'),
                $this->pdf('Review & cek pemahaman: '.$subject, $course['pdf_url'] ?? $this->coursePdf($course), 'PDF review'),
            ]],
        ];

        return $stages;
    }

    private function stageCount(array $course): int
    {
        return count($course['custom_stages'] ?? []) ?: ($course['id'] === 'laravel-web' ? count(LaravelWebCurriculum::modules()) : 5);
    }

    private function allCourses(): array
    {
        return array_merge($this->academicCourses(), $this->independentCourses());
    }

    private function bundlePrices(): array
    {
        return ['SD' => 299000, 'SMP' => 399000, 'SMA' => 499000];
    }

    private function signedIn(Request $request): ?array
    {
        return $request->session()->get('user');
    }

    private function accountKey(Request $request): string
    {
        return hash('sha256', strtolower((string) $request->session()->get('user.email')));
    }

    private function accountValue(Request $request, string $field, mixed $default = null): mixed
    {
        return $request->session()->get('account_data.'.$this->accountKey($request).'.'.$field, $default);
    }

    private function putAccountValue(Request $request, string $field, mixed $value): void
    {
        $request->session()->put('account_data.'.$this->accountKey($request).'.'.$field, $value);
    }

    private function isOnboarded(Request $request): bool
    {
        return in_array($this->accountValue($request, 'learner_type'), ['SD', 'SMP', 'SMA', 'NON-AKADEMIK', 'Independen'], true);
    }

    private function requireLearner(Request $request): ?RedirectResponse
    {
        if (!$this->signedIn($request)) return redirect()->route('login')->with('notice', 'Masuk dahulu untuk menjelajahi Aula Nocturna.');
        if ($this->signedIn($request)['role'] !== 'user') return redirect()->route('admin');
        if (!$this->isOnboarded($request)) return redirect()->route('survey');
        return null;
    }

    private function owns(Request $request, array $course): bool
    {
        foreach (DB::table('course_purchases')->where('purchaser_email', strtolower((string) $request->session()->get('user.email')))->get() as $purchase) {
            if ($course['type'] === 'academic' && $purchase->kind === 'school' && $purchase->grade === $course['grade']) return true;
            if (in_array($course['id'], json_decode($purchase->course_ids ?: '[]', true) ?: [], true)) return true;
        }
        if ($course['type'] === 'academic') {
            return in_array($course['grade'], $this->accountValue($request, 'academic_bundles', []), true)
                || in_array($course['id'], $this->accountValue($request, 'free_academic', []), true);
        }
        return in_array($course['id'], $this->accountValue($request, 'independent_courses', []), true);
    }

    private function allowedCourses(Request $request): array
    {
        $type = $this->accountValue($request, 'learner_type');
        $allAcademic = $this->academicCourses();
        if (in_array($type, ['NON-AKADEMIK', 'Independen'], true)) return array_merge($this->independentCourses(), $allAcademic);
        return array_values(array_filter($allAcademic, fn ($course) => $course['grade'] === $type));
    }

    public function home(Request $request): View|RedirectResponse
    {
        if (!$this->signedIn($request)) return redirect()->route('login');
        if ($this->signedIn($request)['role'] === 'admin') return redirect()->route('admin');
        if (!$this->isOnboarded($request)) return redirect()->route('survey');
        $query = trim((string) $request->query('q', ''));
        $courses = $this->allowedCourses($request);
        if ($query !== '') $courses = array_values(array_filter($courses, fn ($course) => stripos($course['title'].' '.$course['category'].' '.$course['description'], $query) !== false));
        $independent = array_values(array_filter($courses, fn ($course) => $course['type'] === 'independent'));
        $academic = array_values(array_filter($courses, fn ($course) => $course['type'] === 'academic'));
        $academicByGrade = [];
        foreach (['SD', 'SMP', 'SMA'] as $grade) $academicByGrade[$grade] = array_values(array_filter($academic, fn ($course) => $course['grade'] === $grade));
        $learnerType = $this->accountValue($request, 'learner_type');
        $ownedIds = array_values(array_map(fn ($course) => $course['id'], array_filter($courses, fn ($course) => $this->owns($request, $course))));
        $recommendedIds = $this->accountValue($request, 'recommendations', []);
        return view('academy.home', compact('query', 'independent', 'academicByGrade', 'learnerType', 'ownedIds', 'recommendedIds'));
    }

    public function catalog(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->requireLearner($request)) return $redirect;
        $learnerType = $this->accountValue($request, 'learner_type');
        $query = trim((string) $request->query('q', ''));
        $typeFilter = (string) $request->query('type', 'all');
        $gradeFilter = (string) $request->query('grade', 'all');
        if (!in_array($typeFilter, ['all', 'academic', 'independent'], true)) $typeFilter = 'all';
        if (!in_array($gradeFilter, ['all', 'SD', 'SMP', 'SMA'], true)) $gradeFilter = 'all';
        $allAllowedCourses = $this->allowedCourses($request);
        $courses = $allAllowedCourses;
        if ($query !== '') $courses = array_values(array_filter($courses, fn ($course) => stripos($course['title'].' '.$course['category'].' '.$course['description'], $query) !== false));
        if ($typeFilter !== 'all') $courses = array_values(array_filter($courses, fn ($course) => $course['type'] === $typeFilter));
        if ($gradeFilter !== 'all') $courses = array_values(array_filter($courses, fn ($course) => ($course['grade'] ?? null) === $gradeFilter));
        $ownedIds = array_column(array_filter($allAllowedCourses, fn ($course) => $this->owns($request, $course)), 'id');
        $academicOptions = array_values(array_filter($this->academicCourses(), fn ($course) => $learnerType === 'NON-AKADEMIK' || $course['grade'] === $learnerType));
        $bundleOwned = in_array($learnerType, $this->accountValue($request, 'academic_bundles', []), true);
        return view('academy.catalog', compact('courses', 'query', 'typeFilter', 'gradeFilter', 'learnerType', 'ownedIds', 'academicOptions', 'bundleOwned'));
    }

    public function loginPage(Request $request): View|RedirectResponse
    {
        if ($this->signedIn($request)) return redirect()->route($this->signedIn($request)['role'] === 'admin' ? 'admin' : 'home');
        return view('academy.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $email = strtolower($credentials['email']);
        $account = self::DEMO_ACCOUNTS[$email] ?? null;
        $registered = DB::table('users')->where('email', $email)->first();
        if ($account && $account['role'] === 'user' && !$registered) {
            DB::table('users')->insert(['name' => $account['name'], 'email' => $email, 'password' => Hash::make($account['password']), 'role' => 'user', 'learner_type' => null, 'is_demo' => true, 'created_at' => now(), 'updated_at' => now()]);
            $registered = DB::table('users')->where('email', $email)->first();
            $this->notify('admin@aula.id', 'registration', 'Akun demo pelajar diaktifkan', $account['name'].' masuk menggunakan akun demo pelajar.');
        }
        $valid = $account && hash_equals($account['password'], $credentials['password']);
        if (!$valid && $registered) $valid = Hash::check($credentials['password'], $registered->password);
        if (!$valid) return back()->withErrors(['email' => 'Email atau password tidak cocok.'])->onlyInput('email');
        $profile = $account
            ? array_merge($account, ['learner_type' => $registered->learner_type ?? null])
            : (array) $registered;
        $request->session()->regenerate();
        $request->session()->put('user', ['name' => $profile['name'], 'email' => $email, 'role' => $profile['role'] ?? 'user']);
        if (!empty($profile['learner_type'])) $request->session()->put('account_data.'.hash('sha256', $email).'.learner_type', $profile['learner_type']);
        if (($profile['role'] ?? 'user') === 'admin') return redirect()->route('admin')->with('success', 'Selamat datang di panel admin.');
        return $this->isOnboarded($request) ? redirect()->route('home') : redirect()->route('survey');
    }

    public function registerPage(Request $request): View|RedirectResponse
    {
        if ($this->signedIn($request)) return redirect()->route('home');
        return view('academy.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'email' => ['required', 'email', 'max:160'], 'password' => ['required', 'string', 'min:8', 'confirmed']]);
        $email = strtolower($data['email']);
        if (isset(self::DEMO_ACCOUNTS[$email]) || DB::table('users')->where('email', $email)->exists()) return back()->withErrors(['email' => 'Email ini sudah terdaftar.'])->withInput($request->only('name', 'email'));
        $profile = ['name' => $data['name'], 'email' => $email, 'password' => Hash::make($data['password']), 'role' => 'user'];
        DB::table('users')->insert(['name' => $profile['name'], 'email' => $email, 'password' => $profile['password'], 'role' => 'user', 'learner_type' => null, 'created_at' => now(), 'updated_at' => now()]);
        $this->notify('admin@aula.id', 'registration', 'Student baru mendaftar', $profile['name'].' ('.$email.') baru saja membuat akun.');
        $request->session()->regenerate();
        $request->session()->put('user', ['name' => $profile['name'], 'email' => $email, 'role' => 'user']);
        return redirect()->route('survey')->with('success', 'Akun berhasil dibuat. Tentukan jalur belajar Anda.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget(['user', 'checkout']);
        $request->session()->regenerateToken();
        return redirect()->route('login')->with('success', 'Anda berhasil keluar.');
    }

    public function surveyPage(Request $request): View|RedirectResponse
    {
        if (!$this->signedIn($request)) return redirect()->route('login');
        if ($this->signedIn($request)['role'] !== 'user') return redirect()->route('admin');
        return view('academy.survey', ['saved' => $this->accountValue($request, 'survey', [])]);
    }

    public function submitSurvey(Request $request): RedirectResponse
    {
        if (!$this->signedIn($request)) return redirect()->route('login');
        if ($this->signedIn($request)['role'] !== 'user') return redirect()->route('admin');
        $data = $request->validate([
            'learner_type' => ['required', 'in:SD,SMP,SMA,NON-AKADEMIK'],
        ]);
        $this->putAccountValue($request, 'learner_type', $data['learner_type']);
        $this->putAccountValue($request, 'survey', $data);
        DB::table('users')->where('email', strtolower((string) $request->session()->get('user.email')))->update(['learner_type' => $data['learner_type'], 'updated_at' => now()]);
        foreach ($this->customMaterials() as $material) {
            $eligible = $material['audience'] === 'NON-AKADEMIK'
                ? $data['learner_type'] === 'NON-AKADEMIK'
                : in_array($data['learner_type'], [$material['grade'], 'NON-AKADEMIK'], true);
            if ($eligible) $this->notify(strtolower((string) $request->session()->get('user.email')), 'material', 'Materi tersedia untuk Anda', $material['title'].' tersedia di katalog. Lihat stage gratis atau buka akses materi.', $material['id']);
        }
        if ($data['learner_type'] !== 'NON-AKADEMIK') {
            $request->session()->put('checkout', ['kind' => 'school', 'grade' => $data['learner_type']]);
            return redirect()->route('checkout.page')->with('success', 'Jalur akademik dipilih. Tinjau bundle jenjang Anda.');
        }
        return redirect()->route('home')->with('success', 'Jalur Non-akademik dipilih. Pilih materi keterampilan yang ingin dipelajari.');
    }

    public function checkout(Request $request): RedirectResponse
    {
        if (!$this->signedIn($request)) return redirect()->route('login');
        if ($this->signedIn($request)['role'] !== 'user') return redirect()->route('admin');
        if (!$this->isOnboarded($request)) return redirect()->route('survey');
        $kind = $request->input('kind');
        if ($kind === 'school') {
            $data = $request->validate(['grade' => ['required', 'in:SD,SMP,SMA']]);
            abort_unless($data['grade'] === $this->accountValue($request, 'learner_type'), 403);
            $request->session()->put('checkout', ['kind' => 'school', 'grade' => $data['grade']]);
        } elseif ($kind === 'independent') {
            abort_unless(in_array($this->accountValue($request, 'learner_type'), ['NON-AKADEMIK','Independen'], true), 403);
            $valid = array_column($this->independentCourses(), 'id');
            $data = $request->validate(['courses' => ['required', 'array', 'min:1', 'max:5'], 'courses.*' => ['required', 'string', 'in:'.implode(',', $valid)], 'academic_course' => ['nullable', 'string', 'in:'.implode(',', array_column($this->academicCourses(), 'id'))]]);
            $request->session()->put('checkout', ['kind' => 'independent', 'courses' => array_values(array_unique($data['courses'])), 'academic_course' => $data['academic_course'] ?? null]);
        } else {
            return back()->withErrors(['checkout' => 'Pilihan paket tidak valid.']);
        }
        return redirect()->route('checkout.page');
    }

    public function checkoutPage(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->requireLearner($request)) return $redirect;
        $order = $request->session()->get('checkout');
        if (!$order) return redirect()->route('home')->with('notice', 'Pilih bundle atau kursus terlebih dahulu.');
        if ($order['kind'] === 'school') {
            $grade = $order['grade'];
            return view('academy.checkout', ['kind' => 'school', 'grade' => $grade, 'courses' => array_values(array_filter($this->academicCourses(), fn ($c) => $c['grade'] === $grade)), 'subtotal' => $this->bundlePrices()[$grade], 'discount' => 0, 'total' => $this->bundlePrices()[$grade], 'academicAddon' => null]);
        }
        $courses = array_values(array_filter($this->independentCourses(), fn ($c) => in_array($c['id'], $order['courses'], true)));
        $subtotal = array_sum(array_column($courses, 'price'));
        $discount = count($courses) >= 4 ? (int) round($subtotal * 0.15) : (count($courses) >= 2 ? (int) round($subtotal * 0.08) : 0);
        $academicAddon = collect($this->academicCourses())->firstWhere('id', $order['academic_course']);
        return view('academy.checkout', ['kind' => 'independent', 'grade' => null, 'courses' => $courses, 'subtotal' => $subtotal, 'discount' => $discount, 'total' => $subtotal - $discount, 'academicAddon' => $academicAddon]);
    }

    public function completePayment(Request $request): RedirectResponse
    {
        if ($redirect = $this->requireLearner($request)) return $redirect;
        $order = $request->session()->get('checkout');
        if (!$order) return redirect()->route('home');
        $email = strtolower((string) $request->session()->get('user.email'));
        $courseIds = [];
        if ($order['kind'] === 'school') {
            $amount = $this->bundlePrices()[$order['grade']];
        } else {
            $courses = array_values(array_filter($this->independentCourses(), fn ($course) => in_array($course['id'], $order['courses'], true)));
            $subtotal = array_sum(array_column($courses, 'price'));
            $discount = count($courses) >= 4 ? (int) round($subtotal * 0.15) : (count($courses) >= 2 ? (int) round($subtotal * 0.08) : 0);
            $amount = $subtotal - $discount;
            $courseIds = array_column($courses, 'id');
            if (!empty($order['academic_course'])) $courseIds[] = $order['academic_course'];
        }
        DB::table('course_purchases')->insert([
            'purchaser_email' => $email, 'kind' => $order['kind'], 'grade' => $order['grade'] ?? null,
            'course_ids' => json_encode(array_values(array_unique($courseIds))), 'amount' => $amount, 'created_at' => now(),
        ]);
        $buyerName = (string) $request->session()->get('user.name', $email);
        $packageName = $order['kind'] === 'school' ? 'bundle '.$order['grade'] : count($courseIds).' materi Non-akademik/bonus';
        $notificationTitle = $order['kind'] === 'school' ? 'Student sudah membeli bundle' : 'Pembelian paket Non-akademik baru';
        $notificationMessage = $order['kind'] === 'school'
            ? $buyerName.' sudah membeli bundle '.$order['grade'].' senilai Rp'.number_format($amount, 0, ',', '.').'.'
            : $buyerName.' membeli '.$packageName.' senilai Rp'.number_format($amount, 0, ',', '.').'.';
        $this->notify('admin@aula.id', 'purchase', $notificationTitle, $notificationMessage);
        if ($order['kind'] === 'school') {
            $bundles = $this->accountValue($request, 'academic_bundles', []);
            $bundles[] = $order['grade'];
            $this->putAccountValue($request, 'academic_bundles', array_values(array_unique($bundles)));
        } else {
            $owned = $this->accountValue($request, 'independent_courses', []);
            $this->putAccountValue($request, 'independent_courses', array_values(array_unique(array_merge($owned, $order['courses']))));
            if (!empty($order['academic_course'])) {
                $free = $this->accountValue($request, 'free_academic', []);
                $free[] = $order['academic_course'];
                $this->putAccountValue($request, 'free_academic', array_values(array_unique($free)));
            }
        }
        $request->session()->forget('checkout');
        return redirect()->route('dashboard')->with('success', 'Pembayaran demo berhasil. Stage materi yang termasuk paket Anda kini terbuka.');
    }

    public function dashboard(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->requireLearner($request)) return $redirect;
        $courses = array_values(array_filter($this->allowedCourses($request), fn ($course) => $this->owns($request, $course)));
        $progress = $this->accountValue($request, 'progress', []);
        $recommendations = array_values(array_filter($this->allowedCourses($request), fn ($course) => in_array($course['id'], $this->accountValue($request, 'recommendations', []), true) && !$this->owns($request, $course)));
        $learnerType = $this->accountValue($request, 'learner_type');
        $notifications = DB::table('app_notifications')->where('recipient_email', strtolower((string) $request->session()->get('user.email')))->whereIn('type', ['material', 'material_removed', 'admin_reply'])->orderByDesc('id')->limit(20)->get();
        return view('academy.dashboard', compact('courses', 'progress', 'recommendations', 'learnerType', 'notifications'));
    }

    public function feedbackPage(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->requireLearner($request)) return $redirect;
        $email = strtolower((string) $request->session()->get('user.email'));
        $feedback = DB::table('student_feedback')->where('student_email', $email)->orderByDesc('id')->limit(30)->get();
        return view('academy.feedback', compact('feedback'));
    }

    public function submitFeedback(Request $request): RedirectResponse
    {
        if ($redirect = $this->requireLearner($request)) return $redirect;
        $data = $request->validate([
            'subject' => ['required', 'string', 'min:3', 'max:120'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
        ]);
        $email = strtolower((string) $request->session()->get('user.email'));
        $name = (string) $request->session()->get('user.name', 'Student');
        $feedbackId = DB::table('student_feedback')->insertGetId([
            'student_email' => $email,
            'student_name' => $name,
            'subject' => trim($data['subject']),
            'message' => trim($data['message']),
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->notify('admin@aula.id', 'feedback', 'Feedback baru dari student', $name.' mengirim feedback: '.$data['subject'].'.');
        return redirect()->route('feedback')->with('success', 'Feedback terkirim. Admin akan membalas melalui notifikasi di ruang belajarmu.');
    }

    public function markNotificationsRead(Request $request): RedirectResponse
    {
        if (!$this->signedIn($request)) return redirect()->route('login');
        $recipient = $this->signedIn($request)['role'] === 'admin' ? 'admin@aula.id' : strtolower((string) $request->session()->get('user.email'));
        DB::table('app_notifications')->where('recipient_email', $recipient)->whereNull('read_at')->update(['read_at' => now()]);
        return back()->with('success', 'Notifikasi sudah ditandai dibaca.');
    }

    public function updateProgress(Request $request, string $course): RedirectResponse
    {
        if ($redirect = $this->requireLearner($request)) return $redirect;
        $courseData = collect($this->allCourses())->firstWhere('id', $course);
        abort_unless($courseData && $this->owns($request, $courseData), 403);
        $stageCount = $this->stageCount($courseData);
        $data = $request->validate(['stage' => ['required', 'integer', 'between:1,'.$stageCount]]);
        $completed = $this->accountValue($request, 'completed_stages', []);
        $completed[$course] = array_values(array_unique(array_merge($completed[$course] ?? [], [(int) $data['stage']])));
        $this->putAccountValue($request, 'completed_stages', $completed);
        $progress = $this->accountValue($request, 'progress', []);
        $progress[$course] = (int) round(count($completed[$course]) / $stageCount * 100);
        $this->putAccountValue($request, 'progress', $progress);
        return back()->with('success', 'Progress stage diperbarui.');
    }

    public function coursePage(Request $request, string $course): View|RedirectResponse
    {
        if ($redirect = $this->requireLearner($request)) return $redirect;
        $courseData = collect($this->allCourses())->firstWhere('id', $course);
        abort_unless($courseData, 404);
        $type = $this->accountValue($request, 'learner_type');
        abort_unless(in_array($type, ['NON-AKADEMIK','Independen'], true) || $courseData['grade'] === $type, 404);
        $owned = $this->owns($request, $courseData);
        $stages = $this->stagesForCourse($courseData);
        $completedStages = $this->accountValue($request, 'completed_stages', [])[$course] ?? [];
        $grade = $courseData['grade'];
        $bundlePrice = $grade ? $this->bundlePrices()[$grade] : $courseData['price'];
        $totalStages = count($stages);
        return view('academy.course', compact('courseData', 'stages', 'completedStages', 'owned', 'grade', 'bundlePrice', 'type', 'totalStages'));
    }

    public function courseDocument(Request $request, string $course, int $stage, int $resource): mixed
    {
        if ($redirect = $this->requireLearner($request)) return $redirect;
        $courseData = collect($this->allCourses())->firstWhere('id', $course);
        abort_unless($courseData, 404);
        $owned = $this->owns($request, $courseData);
        abort_unless($stage === 0 || $owned, 403);
        $item = $this->stagesForCourse($courseData)[$stage]['resources'][$resource] ?? null;
        $localStorage = Storage::disk('local');
        abort_unless($item && !empty($item['path']) && $localStorage->exists($item['path']), 404);
        return response()->file($localStorage->path($item['path']), [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function admin(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->adminOnly($request)) return $redirect;
        $courses = $this->allCourses();
        $materials = $this->customMaterials(true);
        $activeLearners = DB::table('users')->where('role', 'user')->where('is_demo', false)->count();
        $packageCount = DB::table('course_purchases')->count();
        $revenue = (int) DB::table('course_purchases')->sum('amount');
        $notifications = DB::table('app_notifications')->where('recipient_email', 'admin@aula.id')->orderByDesc('id')->limit(30)->get();
        $unreadNotifications = DB::table('app_notifications')->where('recipient_email', 'admin@aula.id')->whereNull('read_at')->count();
        $feedbacks = DB::table('student_feedback')->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(50)->get();
        return view('academy.admin', compact('courses', 'materials', 'activeLearners', 'packageCount', 'revenue', 'notifications', 'unreadNotifications', 'feedbacks'));
    }

    public function replyToFeedback(Request $request, int $feedback): RedirectResponse
    {
        if ($redirect = $this->adminOnly($request)) return $redirect;
        $data = $request->validate(['admin_reply' => ['required', 'string', 'min:3', 'max:2000']]);
        $item = DB::table('student_feedback')->where('id', $feedback)->first();
        abort_unless($item, 404);
        $reply = trim($data['admin_reply']);
        DB::table('student_feedback')->where('id', $feedback)->update([
            'admin_reply' => $reply,
            'status' => 'replied',
            'replied_at' => now(),
            'updated_at' => now(),
        ]);
        $this->notify($item->student_email, 'admin_reply', 'Balasan admin untuk feedback Anda', $item->subject.': '.$reply);
        return redirect()->route('admin')->with('success', 'Balasan terkirim. Student akan menerima notifikasi di dashboard.');
    }

    public function materialCreate(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->adminOnly($request)) return $redirect;
        return view('academy.material-form', ['material' => null]);
    }

    public function materialEdit(Request $request, string $material): View|RedirectResponse
    {
        if ($redirect = $this->adminOnly($request)) return $redirect;
        $item = collect($this->customMaterials(true))->firstWhere('id', $material);
        abort_unless($item, 404);
        return view('academy.material-form', ['material' => $item]);
    }

    public function materialDeleteConfirmation(Request $request, string $material): View|RedirectResponse
    {
        if ($redirect = $this->adminOnly($request)) return $redirect;
        $item = collect($this->customMaterials(true))->firstWhere('id', $material);
        abort_unless($item, 404);
        return view('academy.material-delete', ['material' => $item]);
    }

    public function materialDelete(Request $request, string $material): RedirectResponse
    {
        if ($redirect = $this->adminOnly($request)) return $redirect;
        $items = $this->customMaterials(true);
        $item = collect($items)->firstWhere('id', $material);
        abort_unless($item, 404);
        $remaining = array_values(array_filter($items, fn ($entry) => $entry['id'] !== $material));
        $saved = Storage::disk('local')->put('materials.json', json_encode($remaining, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if (!$saved) throw new \RuntimeException('Materi tidak dapat dihapus dari penyimpanan.');

        $recipients = [];
        if (($item['status'] ?? '') === 'published') {
            foreach (DB::table('users')->where('role', 'user')->get(['email', 'learner_type']) as $user) {
                $eligible = $item['audience'] === 'NON-AKADEMIK'
                    ? in_array($user->learner_type, ['NON-AKADEMIK', 'Independen'], true)
                    : in_array($user->learner_type, [$item['grade'] ?? null, 'NON-AKADEMIK', 'Independen'], true);
                if ($eligible) $recipients[strtolower($user->email)] = true;
            }
        }
        $purchaseRows = DB::table('course_purchases')->get();
        foreach ($purchaseRows as $purchase) {
            $ids = json_decode($purchase->course_ids ?: '[]', true) ?: [];
            if (in_array($material, $ids, true)) $recipients[strtolower($purchase->purchaser_email)] = true;
        }
        DB::transaction(function () use ($purchaseRows, $material, $recipients, $item): void {
            foreach ($purchaseRows as $purchase) {
                $ids = json_decode($purchase->course_ids ?: '[]', true) ?: [];
                if (in_array($material, $ids, true)) {
                    DB::table('course_purchases')->where('id', $purchase->id)->update([
                        'course_ids' => json_encode(array_values(array_filter($ids, fn ($id) => $id !== $material))),
                    ]);
                }
            }
            DB::table('app_notifications')->where('course_id', $material)->where('type', 'material')->whereNull('read_at')->update(['read_at' => now()]);
            foreach (array_keys($recipients) as $email) $this->notify($email, 'material_removed', 'Materi telah dihapus', 'Materi “'.$item['title'].'” sudah tidak tersedia di katalog.', null);
        });

        $pathsStillInUse = collect($remaining)->flatMap(fn ($entry) => collect($entry['custom_stages'] ?? [])->flatMap(fn ($stage) => collect($stage['resources'] ?? [])->pluck('path')))->filter()->all();
        foreach (collect($item['custom_stages'] ?? [])->flatMap(fn ($stage) => collect($stage['resources'] ?? [])->pluck('path'))->filter()->unique() as $path) {
            if (!in_array($path, $pathsStillInUse, true)) Storage::disk('local')->delete($path);
        }
        return redirect()->route('admin')->with('success', 'Materi dihapus. Student terkait sudah diberi notifikasi dan referensi pembelian diperbarui.');
    }

    public function materialSave(Request $request, ?string $material = null): RedirectResponse
    {
        if ($redirect = $this->adminOnly($request)) return $redirect;
        $existing = $material ? collect($this->customMaterials(true))->firstWhere('id', $material) : null;
        abort_if($material && !$existing, 404);
        $data = $this->materialFormData($request, $existing);
        $this->saveCustomMaterial($data);
        if ($data['status'] === 'published' && ($existing['status'] ?? null) !== 'published') $this->notifyUsersAboutMaterial($data);
        $message = $data['status'] === 'published' ? 'Materi selesai dibuat dan kini tampil di katalog student.' : 'Draf materi berhasil disimpan; hanya admin yang dapat melihatnya.';
        return redirect()->route('admin')->with('success', $message);
    }

    public function resetDemo(Request $request): RedirectResponse
    {
        $request->session()->forget(['registered_users', 'account_data', 'checkout', 'user']);
        return redirect()->route('login')->with('success', 'Data demo pada sesi ini berhasil direset.');
    }
}
