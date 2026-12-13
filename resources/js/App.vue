
<script setup lang="ts">
import { ref, computed } from 'vue'

const activeMenu = ref('dashboard')

const menu = [
  { id: 'dashboard', label: 'داشبورد', icon: '▦' },
  { id: 'risks', label: 'فهرست ریسک‌ها', icon: '◈' },
  { id: 'assessments', label: 'ارزیابی ریسک', icon: '◎' },
  { id: 'controls', label: 'کنترل‌ها', icon: '◉' },
  { id: 'reports', label: 'گزارش‌ها', icon: '▤' },
  { id: 'users', label: 'کاربران و دسترسی‌ها', icon: '♙' },
]

const risks = [
  { id: 'R-001', title: 'دسترسی غیرمجاز به اطلاعات', category: 'امنیت اطلاعات', score: 20, level: 'بحرانی' },
  { id: 'R-002', title: 'اختلال در سرویس‌های حیاتی', category: 'تداوم کسب‌وکار', score: 16, level: 'زیاد' },
  { id: 'R-003', title: 'وابستگی به تأمین‌کننده', category: 'عملیاتی', score: 12, level: 'زیاد' },
  { id: 'R-004', title: 'عدم انطباق با الزامات', category: 'تطبیق', score: 6, level: 'متوسط' },
]

const criticalCount = computed(() =>
  risks.filter(r => r.level === 'بحرانی').length
)
</script>

<template>
  <div dir="rtl" class="app-shell">
    <aside class="sidebar">
      <div class="brand">
        <div class="brand-icon">R</div>
        <div>
          <strong>Raymand Risk</strong>
          <small>AI Risk Management</small>
        </div>
      </div>

      <div class="workspace">
        <small>سازمان فعال</small>
        <strong>سازمان نمونه</strong>
      </div>

      <nav>
        <button
          v-for="item in menu"
          :key="item.id"
          :class="{ active: activeMenu === item.id }"
          @click="activeMenu = item.id"
        >
          <span>{{ item.icon }}</span>
          {{ item.label }}
        </button>
      </nav>

      <div class="sidebar-footer">
        نسخه اولیه محصول · 1.0
      </div>
    </aside>

    <main class="main-content">
      <header class="topbar">
        <div>
          <strong>مدیریت ریسک سازمانی</strong>
          <small> / {{ menu.find(m => m.id === activeMenu)?.label }}</small>
        </div>
        <div class="profile">
          <span class="avatar">A</span>
          <span>مدیر سیستم</span>
        </div>
      </header>

      <section class="page">
        <div class="page-heading">
          <div>
            <h1>داشبورد مدیریتی</h1>
            <p>نمای کلی وضعیت ریسک‌ها و عملکرد سازمان</p>
          </div>
          <button class="primary-button">+ ثبت ریسک جدید</button>
        </div>

        <div class="stats-grid">
          <article class="stat-card">
            <span>کل ریسک‌ها</span>
            <strong>۱۲۸</strong>
            <small>ریسک‌های ثبت‌شده</small>
          </article>
          <article class="stat-card danger">
            <span>ریسک‌های بحرانی</span>
            <strong>{{ criticalCount }}</strong>
            <small>نیازمند اقدام فوری</small>
          </article>
          <article class="stat-card warning">
            <span>اقدامات باز</span>
            <strong>۲۴</strong>
            <small>در انتظار پیگیری</small>
          </article>
          <article class="stat-card success">
            <span>کنترل‌های مؤثر</span>
            <strong>۸۶٪</strong>
            <small>اثربخشی کنترل‌ها</small>
          </article>
        </div>

        <div class="content-grid">
          <section class="panel risk-panel">
            <div class="panel-heading">
              <h2>ریسک‌های مهم</h2>
              <button class="text-button" @click="activeMenu = 'risks'">
                مشاهده همه
              </button>
            </div>

            <div class="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>شناسه</th>
                    <th>عنوان ریسک</th>
                    <th>حوزه</th>
                    <th>امتیاز</th>
                    <th>سطح</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="risk in risks" :key="risk.id">
                    <td>{{ risk.id }}</td>
                    <td>{{ risk.title }}</td>
                    <td>{{ risk.category }}</td>
                    <td>{{ risk.score }}</td>
                    <td>
                      <span class="level" :class="risk.level">
                        {{ risk.level }}
                      </span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>

          <section class="panel">
            <div class="panel-heading">
              <h2>وضعیت اقدامات</h2>
            </div>
            <div class="progress-item">
              <div><span>تکمیل‌شده</span><strong>۶۸٪</strong></div>
              <div class="progress"><i style="width:68%"></i></div>
            </div>
            <div class="progress-item">
              <div><span>در حال اجرا</span><strong>۲۲٪</strong></div>
              <div class="progress"><i style="width:22%"></i></div>
            </div>
            <div class="progress-item">
              <div><span>شروع‌نشده</span><strong>۱۰٪</strong></div>
              <div class="progress"><i style="width:10%"></i></div>
            </div>
            <div class="ai-box">
              <strong>✦ دستیار هوشمند ریسک</strong>
              <p>تحلیل و پیشنهادهای هوشمند در مراحل بعدی فعال می‌شوند.</p>
            </div>
          </section>
        </div>
      </section>
    </main>
  </div>
</template>

<style>
@import url('https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700;800&display=swap');

* { box-sizing: border-box; }

body {
  margin: 0;
  font-family: 'Vazirmatn', sans-serif;
  background: #f5f7fb;
  color: #172033;
}

button { font: inherit; cursor: pointer; }

.app-shell { display: flex; min-height: 100vh; }

.sidebar {
  width: 250px;
  background: #111c32;
  color: white;
  padding: 24px 16px;
  display: flex;
  flex-direction: column;
  flex-shrink: 0;
}

.brand { display: flex; align-items: center; gap: 12px; margin-bottom: 32px; }
.brand-icon { background: #3678e5; padding: 10px 14px; border-radius: 10px; font-weight: 800; }
.brand strong, .brand small { display: block; }
.brand small { color: #9cabc4; font-size: 11px; }

.workspace { background: #1d2b45; padding: 14px; border-radius: 10px; margin-bottom: 24px; }
.workspace small, .workspace strong { display: block; }
.workspace small { color: #9cabc4; margin-bottom: 5px; }

nav { display: grid; gap: 7px; }
nav button {
  border: 0; background: transparent; color: #b6c1d3;
  text-align: right; padding: 12px; border-radius: 8px;
}
nav button span { margin-left: 10px; }
nav button.active, nav button:hover { background: #263a5d; color: white; }

.sidebar-footer { margin-top: auto; color: #8291aa; font-size: 11px; padding: 16px 5px 0; }

.main-content { flex: 1; min-width: 0; }
.topbar {
  height: 76px; background: white; border-bottom: 1px solid #e8edf4;
  padding: 0 32px; display: flex; align-items: center; justify-content: space-between;
}
.topbar small { color: #8490a3; }
.profile { display: flex; align-items: center; gap: 10px; font-size: 13px; }
.avatar { background: #e8efff; color: #2863c7; padding: 8px 12px; border-radius: 50%; }

.page { padding: 32px; }
.page-heading { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; }
h1 { font-size: 23px; margin: 0 0 5px; }
.page-heading p { color: #8994a6; font-size: 13px; margin: 0; }

.primary-button { background: #2868d7; color: white; border: 0; border-radius: 8px; padding: 11px 18px; }
.stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 22px; }
.stat-card, .panel { background: white; border: 1px solid #edf0f5; border-radius: 12px; padding: 20px; }
.stat-card span, .stat-card small { display: block; color: #8994a6; font-size: 12px; }
.stat-card strong { display: block; font-size: 29px; margin: 12px 0 5px; }
.stat-card.danger strong { color: #dc4545; }
.stat-card.warning strong { color: #d18b20; }
.stat-card.success strong { color: #15966a; }

.content-grid { display: grid; grid-template-columns: 2fr 1fr; gap: 18px; }
.panel-heading { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; }
.panel-heading h2 { font-size: 15px; margin: 0; }
.text-button { border: 0; background: transparent; color: #2868d7; font-size: 12px; }

table { width: 100%; border-collapse: collapse; text-align: right; font-size: 12px; }
th { color: #8994a6; font-weight: 500; background: #f8f9fc; }
td, th { padding: 14px 9px; border-bottom: 1px solid #edf0f5; white-space: nowrap; }
.level { padding: 5px 9px; border-radius: 20px; font-size: 11px; }
.level.بحرانی { color: #d63f3f; background: #fff0f0; }
.level.زیاد { color: #ca831d; background: #fff7e8; }
.level.متوسط { color: #2872c7; background: #edf5ff; }

.progress-item { margin: 22px 0; }
.progress-item div:first-child { display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 9px; }
.progress { height: 8px; border-radius: 10px; background: #edf0f5; overflow: hidden; }
.progress i { display: block; height: 100%; background: #3478df; border-radius: 10px; }

.ai-box { background: #f0f5ff; border-radius: 10px; padding: 15px; margin-top: 30px; color: #2458a7; }
.ai-box p { font-size: 11px; line-height: 2; margin-bottom: 0; }

@media (max-width: 1000px) {
  .stats-grid { grid-template-columns: repeat(2, 1fr); }
  .content-grid { grid-template-columns: 1fr; }
}
@media (max-width: 650px) {
  .sidebar { width: 70px; padding: 15px 8px; }
  .brand div:not(.brand-icon), .workspace, nav button:not(.active), .sidebar-footer { display: none; }
  nav button { font-size: 0; text-align: center; }
  .page { padding: 18px 12px; }
  .topbar { padding: 0 14px; }
  .stats-grid { gap: 9px; }
  .stat-card { padding: 13px; }
  .page-heading { align-items: flex-start; gap: 10px; }
  .table-wrap { overflow-x: auto; }
}
</style>
