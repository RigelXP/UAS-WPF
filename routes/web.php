<?php

use App\Http\Controllers\AcademyController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AcademyController::class, 'home'])->name('home');
Route::get('/courses', [AcademyController::class, 'catalog'])->name('courses');
Route::get('/sitemap.xml', function () {
    $loginUrl = e(route('login'));
    return response("<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\"><url><loc>{$loginUrl}</loc></url></urlset>", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
})->name('sitemap');
Route::get('/login', [AcademyController::class, 'loginPage'])->name('login');
Route::post('/login', [AcademyController::class, 'login'])->name('login.submit');
Route::get('/register', [AcademyController::class, 'registerPage'])->name('register');
Route::post('/register', [AcademyController::class, 'register'])->name('register.submit');
Route::post('/logout', [AcademyController::class, 'logout'])->name('logout');
Route::get('/survey', [AcademyController::class, 'surveyPage'])->name('survey');
Route::post('/survey', [AcademyController::class, 'submitSurvey'])->name('survey.submit');
Route::post('/checkout', [AcademyController::class, 'checkout'])->name('checkout');
Route::get('/checkout', [AcademyController::class, 'checkoutPage'])->name('checkout.page');
Route::post('/checkout/complete', [AcademyController::class, 'completePayment'])->name('checkout.complete');
Route::get('/dashboard', [AcademyController::class, 'dashboard'])->name('dashboard');
Route::get('/feedback', [AcademyController::class, 'feedbackPage'])->name('feedback');
Route::post('/feedback', [AcademyController::class, 'submitFeedback'])->name('feedback.submit');
Route::post('/notifications/read', [AcademyController::class, 'markNotificationsRead'])->name('notifications.read');
Route::get('/courses/{course}', [AcademyController::class, 'coursePage'])->name('course.show');
Route::get('/courses/{course}/stages/{stage}/documents/{resource}', [AcademyController::class, 'courseDocument'])->name('course.document');
Route::post('/courses/{course}/progress', [AcademyController::class, 'updateProgress'])->name('progress');
Route::get('/admin', [AcademyController::class, 'admin'])->name('admin');
Route::post('/admin/feedback/{feedback}/reply', [AcademyController::class, 'replyToFeedback'])->name('admin.feedback.reply');
Route::get('/admin/materials/create', [AcademyController::class, 'materialCreate'])->name('admin.materials.create');
Route::post('/admin/materials', [AcademyController::class, 'materialSave'])->name('admin.materials.store');
Route::get('/admin/materials/{material}/edit', [AcademyController::class, 'materialEdit'])->name('admin.materials.edit');
Route::get('/admin/materials/{material}/delete', [AcademyController::class, 'materialDeleteConfirmation'])->name('admin.materials.delete.confirm');
Route::post('/admin/materials/{material}/delete', [AcademyController::class, 'materialDelete'])->name('admin.materials.delete');
Route::post('/admin/materials/{material}', [AcademyController::class, 'materialSave'])->name('admin.materials.update');
Route::post('/demo/reset', [AcademyController::class, 'resetDemo'])->name('demo.reset');
