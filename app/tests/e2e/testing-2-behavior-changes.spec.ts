import { expect, test, type Page } from '@playwright/test';

const TUTOR_EMAIL = 'tutor@e2e.test';
const STUDENT_EMAIL = 'murid1@e2e.test';
const PASSWORD = 'password';

async function login(page: Page, email: string, password = PASSWORD): Promise<void> {
    await page.goto('/login');
    await page.getByLabel(/email/i).fill(email);
    await page.getByLabel(/kata sandi|password/i).fill(password);
    await page.getByRole('button', { name: /masuk|log in/i }).click();
    await page.waitForURL((url) => !url.pathname.endsWith('/login'), { timeout: 15000 });
}

test.describe('Testing 2 — Behavior Changes & Feature Requests', () => {
    test('T2-02: Single "Buat Konten" button opens modal with 3 content creation options', async ({ page }) => {
        await login(page, TUTOR_EMAIL);
        await page.goto('/tutor/materials');

        // Header should show single "Buat Konten" button, not 3 separate buttons
        const buatKontenBtn = page.getByRole('button', { name: /Buat Konten/i });
        await expect(buatKontenBtn).toBeVisible();
        await expect(page.getByRole('link', { name: 'Buat video' })).toHaveCount(0);

        // Clicking opens modal dialog with all 3 creation links
        await buatKontenBtn.click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toBeVisible();
        await expect(dialog.getByRole('link', { name: /Buat artikel/i })).toBeVisible();
        await expect(dialog.getByRole('link', { name: /Buat video/i })).toBeVisible();
        await expect(dialog.getByRole('link', { name: /Buat kuis/i })).toBeVisible();
    });

    test('T2-01, T2-03 & T2-04: Video edit + 1-click Terbitkan redirects to published video view & Back confirmation dialog', async ({ page }) => {
        await login(page, TUTOR_EMAIL);
        await page.goto('/tutor/materials');

        // Open existing video editor
        const videoCard = page.locator('.hover-lift').filter({ hasText: 'Video Kuadrat E2E' }).first();
        await videoCard.getByRole('link', { name: /Edit/i }).click();
        await page.waitForURL(/\/tutor\/materials\/\d+\/video\/edit/);

        // T2-03: Click "Kembali ke pustaka" opens alertdialog with exact confirmation text
        await page.getByRole('button', { name: /Kembali ke pustaka/i }).click();
        const alertDialog = page.getByRole('alertdialog');
        await expect(alertDialog).toBeVisible();
        await expect(alertDialog).toContainText('Yakin mau kembali? Perubahan akan terbuang.');
        await alertDialog.getByRole('button', { name: 'Batal' }).click();
        await expect(alertDialog).toHaveCount(0);

        // T2-04: Edit video URL and click "Terbitkan" in 1 click -> redirects to published video Show page
        await page.locator('#youtube-url').fill('https://www.youtube.com/watch?v=9bZkp7q19f0');
        await page.getByRole('button', { name: /^Terbitkan$/i }).click();
        await page.waitForURL(/\/tutor\/materials\/\d+$/);

        await expect(page.locator('iframe[src*="9bZkp7q19f0"]')).toBeVisible();
        await expect(page.getByText('Terbit', { exact: true })).toBeVisible();
    });

    test('T2-05, T2-06 & T2-11 (Editor): Quiz Editor has Tetapkan Timer, Pratinjau Soal modal, and Tambah soal below last question', async ({
        page,
    }) => {
        await login(page, TUTOR_EMAIL);
        await page.goto('/tutor/materials');

        const quizCard = page.locator('.hover-lift').filter({ hasText: 'Kuis Matematika E2E' }).first();
        await quizCard.getByRole('link', { name: /Edit/i }).click();
        await page.waitForURL(/\/tutor\/materials\/\d+\/quiz\/edit/);

        // T2-11: Tetapkan Timer checkbox + HH:mm input
        const timerCheckbox = page.locator('#quiz-timer-enabled');
        const timerInput = page.locator('#quiz-timer-duration');
        await expect(timerCheckbox).toBeChecked();
        await expect(timerInput).toHaveValue('00:30');

        // Unchecking disables HH:mm input; re-checking enables it
        await timerCheckbox.uncheck();
        await expect(timerInput).toBeDisabled();
        await timerCheckbox.check();
        await expect(timerInput).toBeEnabled();

        // T2-06: "+ Tambah soal" button is positioned below the last question card
        const lastQuestionHeading = page.getByText(/Soal 2\b/).first();
        const addQuestionBtn = page.getByRole('button', { name: /Tambah soal/i });
        const lastQuestionBox = await lastQuestionHeading.boundingBox();
        const addBtnBox = await addQuestionBtn.boundingBox();
        expect(lastQuestionBox).not.toBeNull();
        expect(addBtnBox).not.toBeNull();
        expect(addBtnBox!.y).toBeGreaterThan(lastQuestionBox!.y);

        // T2-05: Pratinjau Soal button opens student preview modal with KaTeX and no answer key
        await page.getByRole('button', { name: /Pratinjau Soal/i }).click();
        const previewDialog = page.getByRole('dialog');
        await expect(previewDialog).toBeVisible();
        await expect(previewDialog).toContainText('Kuis Matematika E2E');
        await expect(previewDialog).toContainText('30 menit');
        await expect(previewDialog.locator('.katex').first()).toBeVisible();
        await expect(previewDialog).not.toContainText('Kunci jawaban benar');
        await previewDialog.getByRole('button', { name: 'Tutup Pratinjau', exact: true }).click();
    });

    test('T2-08: Tutor Daily Plan supports multi-select materials & separates student list from search box', async ({ page }) => {
        await login(page, TUTOR_EMAIL);
        await page.goto('/tutor/daily-plans');

        // Separate student search box and selected student listing
        const searchStudentInput = page.locator('#search-student-input');
        await expect(searchStudentInput).toBeVisible();
        const selectedList = page.getByLabel('Daftar murid terpilih');
        await expect(selectedList).toBeVisible();
        await expect(selectedList).toContainText('Murid Satu E2E');

        // Add second student via search box
        await searchStudentInput.click();
        await searchStudentInput.fill('Murid Dua');
        await page.getByRole('option', { name: /Murid Dua E2E/i }).click();
        await expect(selectedList).toContainText('Murid Dua E2E');

        // Multi-select article picker: select second article as well (2 articles)
        const articleInput = page.locator('#slot-article');
        await articleInput.click();
        await articleInput.fill('Artikel Pecahan 2');
        await page.getByRole('option', { name: /Artikel Pecahan 2/i }).click();
        await page.getByRole('button', { name: /Simpan tasklist/i }).click();
        await expect(page.getByRole('status')).toContainText(/Tasklist|disimpan/i);
    });

    test('T2-13: Tutor Student Progress has datepicker and clickable row expanding material & prayer breakdown', async ({ page }) => {
        await login(page, TUTOR_EMAIL);
        await page.goto('/tutor/students/progress');

        const dateInput = page.locator('#progress-date-filter');
        await expect(dateInput).toBeVisible();

        // Click student row to expand details
        await page.getByRole('button', { name: /Murid Satu E2E/i }).click();
        await expect(page.getByText(/Progres Materi/i)).toBeVisible();
        await expect(page.getByText(/Progres Sholat/i)).toBeVisible();
        await expect(page.getByText('Subuh', { exact: true })).toBeVisible();
        await expect(page.getByText('Artikel Pecahan 1')).toBeVisible();
    });

    test('T2-14: Tutor Essay Review shows per-quiz listing -> per-student progress table', async ({ page }) => {
        await login(page, TUTOR_EMAIL);
        await page.goto('/tutor/essays');

        await expect(page.getByRole('heading', { name: /Daftar kuis & penilaian/i })).toBeVisible();
        await page.getByRole('button', { name: /Kuis Matematika E2E/i }).click();
        await page.waitForURL(/\/tutor\/essays\?quiz=\d+/);

        await expect(page.getByRole('heading', { name: 'Kuis Matematika E2E' })).toBeVisible();
        await expect(page.getByRole('cell', { name: /Murid Satu E2E/i })).toBeVisible();
        await expect(page.getByText('Belum Mengerjakan').first()).toBeVisible();
    });

    test('T2-07, T2-09, T2-10, T2-11 & T2-12: Student Kelas Saya, Class Badge, Sholat at Bottom, KaTeX, Countdown & Rhythm Redirect', async ({
        page,
    }) => {
        await login(page, STUDENT_EMAIL);

        // T2-07: Student Dashboard shows "Kelas Saya"
        await page.goto('/dashboard');
        await expect(page.getByRole('heading', { name: 'Kelas Saya' })).toBeVisible();
        await expect(page.getByText('Kelas Matematika E2E').first()).toBeVisible();

        // T2-07: Student Materials page shows "Kelas Saya" and class name badge (NOT "Terbit")
        await page.goto('/student/materials');
        await expect(page.getByRole('heading', { name: 'Kelas Saya' })).toBeVisible();
        await expect(page.getByText('Kelas Matematika E2E').first()).toBeVisible();
        await expect(page.getByText('Terbit', { exact: true })).toHaveCount(0);

        // T2-09: Student Daily Rhythm has "Lima waktu sholat" below "Materi hari ini"
        await page.goto('/student/daily-rhythm');
        const materiHeading = page.getByRole('heading', { name: /Materi hari ini/i });
        const sholatHeading = page.getByRole('heading', { name: /Lima waktu sholat/i });
        await expect(materiHeading).toBeVisible();
        await expect(sholatHeading).toBeVisible();
        const materiBox = await materiHeading.boundingBox();
        const sholatBox = await sholatHeading.boundingBox();
        expect(materiBox).not.toBeNull();
        expect(sholatBox).not.toBeNull();
        expect(sholatBox!.y).toBeGreaterThan(materiBox!.y);

        // T2-10 & T2-11: Student Quiz renders KaTeX math & live countdown timer
        const quizRow = page.locator('li, div').filter({ hasText: 'Kuis Matematika E2E' }).locator('a[href*="/student/quizzes/"]').first();
        await quizRow.click();
        await page.waitForURL(/\/student\/quizzes\/\d+/);

        const countdown = page.getByTestId('quiz-countdown');
        await expect(countdown).toBeVisible();
        await expect(countdown).toHaveText(/^\d{2}:\d{2}(:\d{2})?$/);

        // KaTeX elements rendered for both prompt & choice
        await expect(page.locator('.katex').first()).toBeVisible();

        // Answer choice & essay and submit quiz
        await page.locator('input[type="radio"]').first().check();
        await page.locator('textarea').first().fill('Jawaban esai murid E2E');
        await page.getByRole('button', { name: /Kirim kuis/i }).click();
        await page.getByRole('button', { name: /Ya, kirim sekarang/i }).click();

        // T2-12: "Kembali ke Ritme hari ini" navigates back to /student/daily-rhythm
        const backRhythmLink = page.getByRole('link', { name: /Kembali ke Ritme hari ini/i });
        await expect(backRhythmLink).toBeVisible();
        await backRhythmLink.click();
        await page.waitForURL(/\/student\/daily-rhythm/);
    });
});
