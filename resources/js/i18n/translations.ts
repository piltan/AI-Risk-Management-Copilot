
export type AppLocale = 'fa' | 'en'

export const translations = {
    fa: {
        app: {
            name: 'دستیار هوشمند مدیریت ریسک',
            subtitle: 'سامانه یکپارچه مدیریت ریسک سازمانی',
        },

        navigation: {
            dashboard: 'داشبورد',
            risks: 'فهرست ریسک‌ها',
            assessment: 'ارزیابی ریسک',
            controls: 'کنترل‌ها',
            reports: 'گزارش‌ها',
            users: 'کاربران و دسترسی‌ها',
            settings: 'تنظیمات',
        },

        common: {
            search: 'جستجو',
            add: 'افزودن',
            edit: 'ویرایش',
            delete: 'حذف',
            save: 'ذخیره',
            cancel: 'انصراف',
            confirm: 'تأیید',
            loading: 'در حال بارگذاری...',
            noData: 'اطلاعاتی برای نمایش وجود ندارد',
            language: 'زبان',
            persian: 'فارسی',
            english: 'انگلیسی',
        },

        dashboard: {
            title: 'داشبورد مدیریتی',
            totalRisks: 'تعداد کل ریسک‌ها',
            criticalRisks: 'ریسک‌های بحرانی',
            highRisks: 'ریسک‌های بالا',
            mitigatedRisks: 'ریسک‌های کنترل‌شده',
            recentRisks: 'ریسک‌های اخیر',
            aiAssistant: 'دستیار هوشمند',
        },

        risk: {
            title: 'مدیریت ریسک',
            code: 'کد ریسک',
            name: 'عنوان ریسک',
            category: 'دسته‌بندی',
            probability: 'احتمال وقوع',
            impact: 'شدت اثر',
            inherent: 'ریسک ذاتی',
            residual: 'ریسک باقیمانده',
            target: 'ریسک هدف',
            owner: 'مالک ریسک',
            status: 'وضعیت',
            treatment: 'برنامه پاسخ به ریسک',
        },

        status: {
            open: 'باز',
            inProgress: 'در حال اقدام',
            closed: 'بسته‌شده',
            accepted: 'پذیرفته‌شده',
        },

        auth: {
            login: 'ورود به سامانه',
            email: 'ایمیل',
            password: 'رمز عبور',
            rememberMe: 'مرا به خاطر بسپار',
            forgotPassword: 'رمز عبور را فراموش کرده‌اید؟',
        },
    },

    en: {
        app: {
            name: 'AI Risk Management Copilot',
            subtitle: 'Integrated Enterprise Risk Management System',
        },

        navigation: {
            dashboard: 'Dashboard',
            risks: 'Risk Register',
            assessment: 'Risk Assessment',
            controls: 'Controls',
            reports: 'Reports',
            users: 'Users & Access',
            settings: 'Settings',
        },

        common: {
            search: 'Search',
            add: 'Add',
            edit: 'Edit',
            delete: 'Delete',
            save: 'Save',
            cancel: 'Cancel',
            confirm: 'Confirm',
            loading: 'Loading...',
            noData: 'No data available',
            language: 'Language',
            persian: 'Persian',
            english: 'English',
        },

        dashboard: {
            title: 'Management Dashboard',
            totalRisks: 'Total Risks',
            criticalRisks: 'Critical Risks',
            highRisks: 'High Risks',
            mitigatedRisks: 'Mitigated Risks',
            recentRisks: 'Recent Risks',
            aiAssistant: 'AI Assistant',
        },

        risk: {
            title: 'Risk Management',
            code: 'Risk ID',
            name: 'Risk Title',
            category: 'Category',
            probability: 'Likelihood',
            impact: 'Impact',
            inherent: 'Inherent Risk',
            residual: 'Residual Risk',
            target: 'Target Risk',
            owner: 'Risk Owner',
            status: 'Status',
            treatment: 'Risk Treatment Plan',
        },

        status: {
            open: 'Open',
            inProgress: 'In Progress',
            closed: 'Closed',
            accepted: 'Accepted',
        },

        auth: {
            login: 'Sign In',
            email: 'Email',
            password: 'Password',
            rememberMe: 'Remember Me',
            forgotPassword: 'Forgot Password?',
        },
    },
} as const
