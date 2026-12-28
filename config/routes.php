<?php
// BẢNG ROUTE — ClubHub: method + mẫu URL → [Controller, action].
// Router duyệt từ trên xuống: route cụ thể (/events/create) phải đứng TRƯỚC route có tham số (/events/{id}).

$router->get('/',                              [HomeController::class, 'index']);

$router->get('/events',                        [EventController::class, 'index']);
$router->get('/events/create',                 [EventController::class, 'create']);
$router->post('/events',                       [EventController::class, 'store']);
$router->get('/events/{id}',                   [EventController::class, 'show']);

// Các route có hậu tố sau {id}. Route ghi dữ liệu chỉ khai báo bằng post():
// GET vào cùng URL sẽ nhận 405 + header Allow: POST (Router tự xử lý), không phải 404.
$router->get('/events/{id}/edit',              [EventController::class, 'edit']);
$router->post('/events/{id}',                  [EventController::class, 'update']);
$router->post('/events/{id}/delete',           [EventController::class, 'destroy']);
$router->get('/events/{id}/attendees',         [EventController::class, 'attendees']);
$router->post('/events/{id}/register',         [RegistrationController::class, 'store']);

$router->get('/my-events',                     [RegistrationController::class, 'index']);
$router->post('/registrations/{id}/cancel',    [RegistrationController::class, 'cancel']);

$router->get('/register',                      [AuthController::class, 'registerForm']);
$router->post('/register',                     [AuthController::class, 'register']);
$router->get('/login',                         [AuthController::class, 'loginForm']);
$router->post('/login',                        [AuthController::class, 'login']);
$router->post('/logout',                       [AuthController::class, 'logout']);
