# APRM Database Security Test Matrix

**File:** `database/audits/008_aprm_security_test_matrix.md`

**Scope:** Migrations 18–35  
**Database:** PostgreSQL 15+  
**Application Role:** `risk_raymand`  
**Privileged Role:** `aprm_rls_validator`

**Status:** Test plan – Not executed

---

## 1. هدف

این سند مجموعه آزمون‌های امنیتی برای بررسی صحت عملکرد کنترل‌های زیر را تعریف می‌کند:

- Multi-Tenancy Isolation
- PostgreSQL Row-Level Security
- Signed Tenant Context
- Role-Based Access Control
- Membership Lifecycle
- SECURITY DEFINER Functions
- Audit Event Integrity
- Actor Authentication and Authorization

تمام آزمون‌ها باید ابتدا در محیط آزمایشی انجام شوند.

هیچ آزمونی نباید روی داده‌های عملیاتی اجرا شود.

---

## 2. پیش‌نیازهای محیط آزمون

دو Tenant مستقل ایجاد شود:

| شناسه | عنوان |
|---|---|
| Tenant A | Organization Alpha |
| Tenant B | Organization Beta |

کاربران آزمایشی:

| کاربر | Tenant | نقش |
|---|---|---|
| User A1 | A | OWNER |
| User A2 | A | ADMIN |
| User A3 | A | RISK_ANALYST |
| User A4 | A | RISK_REVIEWER |
| User B1 | B | OWNER |
| User B2 | B | ADMIN |

نقش‌های دیتابیس:

- risk_raymand
- aprm_rls_validator

نکته: نقش برنامه نباید عضو مستقیم یا غیرمستقیم نقش validator باشد.

---

## 3. آزمون‌های Tenant Isolation

| ID | آزمون | روش | نتیجه مورد انتظار |
|---|---|---|---|
| TEN-001 | خواندن اطلاعات Tenant A | Context معتبر A | فقط داده‌های A |
| TEN-002 | خواندن اطلاعات Tenant B با Context A | تغییر tenant_id درخواست | عدم دسترسی |
| TEN-003 | دسترسی بدون Context | حذف Context امضاشده | رد دسترسی |
| TEN-004 | Context با امضای اشتباه | تغییر signature | رد دسترسی |
| TEN-005 | Context منقضی‌شده | استفاده پس از expiry | رد دسترسی |
| TEN-006 | Context با user اشتباه | تغییر user_id | رد دسترسی |
| TEN-007 | Context با transaction اشتباه | استفاده در transaction دیگر | رد دسترسی |
| TEN-008 | Context با Tenant متفاوت از membership | عدم تطابق Tenant | رد دسترسی |

معیار پذیرش:

هیچ کاربری نباید بتواند اطلاعات Tenant دیگر را مشاهده یا تغییر دهد.

---

## 4. آزمون‌های RLS

| ID | آزمون | روش | نتیجه مورد انتظار |
|---|---|---|---|
| RLS-001 | SELECT در Tenant مجاز | Context معتبر | موفق |
| RLS-002 | SELECT در Tenant غیرمجاز | Context متعلق به Tenant دیگر | صفر رکورد یا رد دسترسی |
| RLS-003 | INSERT با tenant_id اشتباه | Context A و داده B | رد عملیات |
| RLS-004 | UPDATE رکورد Tenant دیگر | Context A | عدم تغییر |
| RLS-005 | DELETE رکورد Tenant دیگر | Context A | عدم حذف |
| RLS-006 | اجرای مستقیم با نقش برنامه بدون Context | حذف GUCها | رد یا عدم مشاهده |
| RLS-007 | استفاده از نقش validator | بررسی دسترسی محدود | فقط عملیات ضروری |

معیار پذیرش:

تمام جداول دارای tenant_id باید RLS فعال و FORCE داشته باشند؛ سیاست‌های دسترسی نیز باید برای هر عملیات به‌صورت جداگانه بررسی شوند.

---

## 5. آزمون‌های Signed Tenant Context

| ID | آزمون | روش | نتیجه مورد انتظار |
|---|---|---|---|
| CTX-001 | Context معتبر | HMAC صحیح | معتبر |
| CTX-002 | HMAC اشتباه | تغییر signature | نامعتبر |
| CTX-003 | Secret نامعتبر | کلید اشتباه | نامعتبر |
| CTX-004 | Secret کوتاه | کمتر از 32 بایت | رد تنظیمات |
| CTX-005 | انقضای Context | expiry گذشته | نامعتبر |
| CTX-006 | انقضای بیش از حد مجاز | expiry بیش از محدودیت | نامعتبر |
| CTX-007 | Transaction mismatch | transaction متفاوت | نامعتبر |
| CTX-008 | Membership غیرفعال | SUSPENDED یا REVOKED | نامعتبر |
| CTX-009 | User غیرفعال | is_active=false | نامعتبر |
| CTX-010 | تغییر Tenant | Tenant متفاوت از Context | نامعتبر |

معیار پذیرش:

اعتبار Context باید به کاربر، Tenant، زمان انقضا و transaction جاری وابسته باشد.

---

## 6. آزمون‌های RBAC و Role Assignment

| ID | آزمون | روش | نتیجه مورد انتظار |
|---|---|---|---|
| RBAC-001 | تخصیص نقش مجاز | OWNER به کاربر | موفق |
| RBAC-002 | تخصیص نقش بدون user.manage | ANALYST | رد |
| RBAC-003 | تخصیص OWNER توسط کاربر غیرمجاز | ADMIN یا نقش دیگر | رد |
| RBAC-004 | تخصیص نقش با مجوزهای بالاتر | Role escalation | رد |
| RBAC-005 | حذف آخرین OWNER | درخواست تغییر نقش | رد |
| RBAC-006 | تغییر نقش با Tenant اشتباه | Context نامعتبر | رد |
| RBAC-007 | تغییر مستقیم role_code | SQL مستقیم با app role | رد |
| RBAC-008 | تخصیص نقش غیرفعال | Role inactive | رد |

معیار پذیرش:

هیچ کاربری نباید بتواند از طریق تخصیص نقش، مجوزهایی بیشتر از سطح مجاز خود به دست آورد.

---

## 7. آزمون‌های Membership Lifecycle

| ID | آزمون | روش | نتیجه مورد انتظار |
|---|---|---|---|
| MEM-001 | دعوت کاربر جدید | INVITE | ایجاد عضویت INVITED |
| MEM-002 | فعال‌سازی دعوت | ACTIVATE | تغییر به ACTIVE |
| MEM-003 | تعلیق عضویت | SUSPEND | تغییر به SUSPENDED |
| MEM-004 | لغو عضویت | REVOKE | تغییر به REVOKED |
| MEM-005 | دعوت مجدد عضویت لغوشده | REINVITE | تغییر همان رکورد |
| MEM-006 | دعوت مجدد دعوت منقضی | REINVITE | تمدید معتبر |
| MEM-007 | فعال‌سازی مجدد عضویت معلق | REACTIVATE | تغییر به ACTIVE |
| MEM-008 | فعال‌سازی عضویت منقضی | REACTIVATE | رد |
| MEM-009 | دعوت مجدد با role نامعتبر | REINVITE | رد |
| MEM-010 | فعال‌سازی مجدد با expiry منقضی | REACTIVATE | رد |
| MEM-011 | دعوت مجدد بدون expires_at معتبر | REINVITE | رد |
| MEM-012 | دعوت مجدد کاربر با عضویت موجود | INSERT جدید | جلوگیری از رکورد تکراری |

معیار پذیرش:

برای هر Tenant و User فقط یک رکورد عضویت وجود داشته باشد.

دعوت مجدد باید همان رکورد موجود را به‌روزرسانی کند.

---

## 8. آزمون‌های Audit Event Integrity

| ID | آزمون | روش | نتیجه مورد انتظار |
|---|---|---|---|
| AUD-001 | ثبت رویداد INVITED | ایجاد دعوت | ثبت رویداد |
| AUD-002 | ثبت REINVITED | دعوت مجدد | ثبت رویداد |
| AUD-003 | ثبت ACTIVATED | فعال‌سازی | ثبت رویداد |
| AUD-004 | ثبت REACTIVATED | فعال‌سازی مجدد | ثبت رویداد |
| AUD-005 | ثبت SUSPENDED | تعلیق | ثبت رویداد |
| AUD-006 | ثبت REVOKED | لغو | ثبت رویداد |
| AUD-007 | ثبت ROLE_CHANGED | تغییر نقش | ثبت رویداد |
| AUD-008 | تغییر actor | تغییر invited_by به کاربر دیگر | رد |
| AUD-009 | actor غیرفعال | عملیات با کاربر غیرفعال | رد |
| AUD-010 | actor بدون membership فعال | عملیات مدیریتی | رد |
| AUD-011 | INSERT مستقیم event | با نقش برنامه | رد |
| AUD-012 | UPDATE مستقیم event | با نقش برنامه | رد |
| AUD-013 | DELETE مستقیم event | با نقش برنامه | رد |
| AUD-014 | تغییر شناسه عضویت | تغییر membership identity | رد |
| AUD-015 | تغییر Tenant عضویت | تغییر tenant_id | رد |

معیار پذیرش:

هر عملیات موفق باید رویداد مناسب داشته باشد.

Actor باید معتبر و قابل شناسایی باشد.

نقش برنامه نباید بتواند رویدادهای ممیزی را دست‌کاری کند.

---

## 9. آزمون‌های SECURITY DEFINER

| ID | آزمون | روش | نتیجه مورد انتظار |
|---|---|---|---|
| SDF-001 | بررسی مالک توابع | Catalog inspection | مالک مورد انتظار |
| SDF-002 | بررسی search_path | Catalog inspection | مسیر ثابت و امن |
| SDF-003 | اجرای تابع بدون مجوز | کاربر غیرمجاز | رد |
| SDF-004 | اجرای تابع با Tenant اشتباه | Context نامعتبر | رد |
| SDF-005 | بررسی PUBLIC EXECUTE | ACL inspection | بدون دسترسی غیرضروری |
| SDF-006 | بررسی SQL injection | ورودی‌های مخرب کنترل‌شده | عدم اجرای SQL دلخواه |
| SDF-007 | بررسی privilege escalation | تغییر role توسط کاربر محدود | رد |

معیار پذیرش:

توابع ممتاز باید مالک مشخص، مجوز حداقلی و search_path امن داشته باشند.

---

## 10. آزمون‌های Database Role Security

| ID | آزمون | روش | نتیجه مورد انتظار |
|---|---|---|---|
| DBR-001 | بررسی SUPERUSER برنامه | Catalog inspection | FALSE |
| DBR-002 | بررسی BYPASSRLS برنامه | Catalog inspection | FALSE |
| DBR-003 | بررسی LOGIN validator | Catalog inspection | FALSE |
| DBR-004 | بررسی SUPERUSER validator | Catalog inspection | FALSE |
| DBR-005 | بررسی BYPASSRLS validator | Catalog inspection | TRUE |
| DBR-006 | بررسی عضویت مستقیم | pg_auth_members | بدون عضویت |
| DBR-007 | بررسی عضویت غیرمستقیم | Recursive membership | بدون مسیر |
| DBR-008 | بررسی مالکیت جداول حساس | Catalog inspection | بدون مالکیت ناخواسته |

---

## 11. آزمون‌های Rollback و Transaction Integrity

| ID | آزمون | روش | نتیجه مورد انتظار |
|---|---|---|---|
| TX-001 | شکست عملیات عضویت | ایجاد خطای کنترل‌شده | Rollback کامل |
| TX-002 | شکست ثبت رویداد | خطای trigger در محیط تست | عدم تغییر عضویت |
| TX-003 | دو عملیات هم‌زمان | دو درخواست روی یک membership | بدون race condition |
| TX-004 | حذف یا تغییر آخرین OWNER هم‌زمان | دو transaction | حفظ محدودیت آخرین OWNER |
| TX-005 | قطع درخواست | پیش از commit | عدم ثبت تغییر ناقص |

معیار پذیرش:

تغییر عضویت و ثبت رویداد باید در یک transaction اتمیک باشند.

---

## 12. شرایط قبولی نهایی

یک آزمون زمانی PASS محسوب می‌شود که:

1. عملیات مجاز با موفقیت انجام شود.
2. عملیات غیرمجاز واقعاً مسدود شود.
3. هیچ داده‌ای خارج از Tenant مجاز افشا نشود.
4. وضعیت دیتابیس پس از عملیات ناموفق بدون تغییر باقی بماند.
5. رویداد ممیزی متناسب ثبت شود.
6. هیچ مسیر غیرمجاز برای افزایش سطح دسترسی وجود نداشته باشد.

نتیجه کلی پروژه تنها زمانی قابل تأیید است که تمام آزمون‌های بحرانی PASS شوند.

---

## 13. قالب ثبت نتایج آزمون

| Test ID | Result | Evidence | Remediation | Retest |
|---|---|---|---|---|
| TEN-001 | NOT RUN | - | - | - |
| CTX-001 | NOT RUN | - | - | - |
| RBAC-001 | NOT RUN | - | - | - |
| MEM-001 | NOT RUN | - | - | - |
| AUD-001 | NOT RUN | - | - | - |
| SDF-001 | NOT RUN | - | - | - |
| DBR-001 | NOT RUN | - | - | - |
| TX-001 | NOT RUN | - | - | - |

**Current Status:** NOT TESTED

**Final Security Approval:** PENDING
