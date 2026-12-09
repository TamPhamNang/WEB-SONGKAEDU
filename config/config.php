<?php
// Cấu hình chung. Sửa thông số CSDL cho phù hợp máy của bạn.

const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'songka_edu';
const DB_USER = 'root';
const DB_PASS = '';                 // XAMPP mặc định để trống

// Đường dẫn gốc của website. Để trống thì tự nhận theo thư mục.
// Ví dụ: '/WEB%20SONGKAEDU' hoặc '/songka'
const BASE_URL = '';

const APP_NAME = 'Song Ka Edu';
const APP_TZ   = 'Asia/Ho_Chi_Minh';

// Đăng nhập
const LOGIN_MAX_FAILS    = 5;       // sai liên tiếp bao nhiêu lần thì tạm khóa
const LOGIN_LOCK_MINUTES = 15;      // tạm khóa trong bao lâu
const SESSION_IDLE_MIN   = 60;      // không thao tác quá thời gian này sẽ phải đăng nhập lại

// Bật khi chạy thử để thấy lỗi PHP; tắt khi triển khai thật.
const APP_DEBUG = true;
