<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Lớp cơ sở cho model nền tảng (không thuộc phạm vi tổ chức).
 *
 * Dùng cho: users, organizations, plans, subscriptions, invoices,
 * platform_notifications, activity_logs.
 */
abstract class BaseModel extends Model {}
