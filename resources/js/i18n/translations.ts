
export type AppLocale = 'fa' | 'en'

export const translations = {
    // ==========================================
    // Persian
    // ==========================================
    fa: {
        app: {
            name: 'دستیار هوشمند مدیریت ریسک',
            subtitle: 'سامانه یکپارچه مدیریت ریسک سازمانی',
            version: 'نسخه اولیه محصول · 1.0',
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

        workspace: {
            activeOrganization: 'سازمان فعال',
            sampleOrganization: 'سازمان نمونه',
        },

        profile: {
            systemAdministrator: 'مدیر سیستم',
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
            back: 'بازگشت',
            next: 'بعدی',
            actions: 'عملیات',
            details: 'جزئیات',
            filter: 'فیلتر',
            export: 'خروجی',
        },

        dashboard: {
            title: 'داشبورد مدیریتی',
            description: 'نمای کلی وضعیت ریسک‌ها و عملکرد سازمان',
            addRisk: 'ثبت ریسک جدید',
            totalRisks: 'کل ریسک‌ها',
            registeredRisks: 'ریسک‌های ثبت‌شده',
            criticalRisks: 'ریسک‌های بحرانی',
            immediateAction: 'نیازمند اقدام فوری',
            openActions: 'اقدامات باز',
            pendingActions: 'در انتظار پیگیری',
            effectiveControls: 'کنترل‌های مؤثر',
            controlEffectiveness: 'اثربخشی کنترل‌ها',
            importantRisks: 'ریسک‌های مهم',
            viewAll: 'مشاهده همه',
            actionStatus: 'وضعیت اقدامات',
            completed: 'تکمیل‌شده',
            inProgress: 'در حال اجرا',
            notStarted: 'شروع‌نشده',
            aiAssistant: 'دستیار هوشمند ریسک',
            aiDescription: 'تحلیل و پیشنهادهای هوشمند در مراحل بعدی فعال می‌شوند.',
        },
        
        riskRegister: {
            title: 'فهرست ریسک‌ها',
            description: 'مشاهده، جستجو و مدیریت ریسک‌های سازمان',
            addRisk: 'ثبت ریسک جدید',
            total: 'کل ریسک‌ها',
            allLevels: 'تمام سطوح ریسک',
            allStatuses: 'تمام وضعیت‌ها',
            listTitle: 'فهرست ریسک‌های ثبت‌شده',
            results: 'مورد',
        },

        risk: {
            title: 'مدیریت ریسک',
            code: 'شناسه',
            name: 'عنوان ریسک',
            category: 'حوزه',
            score: 'امتیاز',
            level: 'سطح ریسک',
            probability: 'احتمال وقوع',
            impact: 'شدت اثر',
            inherent: 'ریسک ذاتی',
            residual: 'ریسک باقیمانده',
            target: 'ریسک هدف',
            owner: 'مالک ریسک',
            status: 'وضعیت',
            treatment: 'برنامه پاسخ به ریسک',
        },

        riskLevels: {
            critical: 'بحرانی',
            high: 'زیاد',
            medium: 'متوسط',
            low: 'پایین',
        },

        sampleRisks: {
            unauthorizedAccess: 'دسترسی غیرمجاز به اطلاعات',
            informationSecurity: 'امنیت اطلاعات',
            serviceDisruption: 'اختلال در سرویس‌های حیاتی',
            businessContinuity: 'تداوم کسب‌وکار',
            vendorDependency: 'وابستگی به تأمین‌کننده',
            operational: 'عملیاتی',
            nonCompliance: 'عدم انطباق با الزامات',
            compliance: 'تطبیق',
        },

        status: {
            open: 'باز',
            inProgress: 'در حال اقدام',
            closed: 'بسته‌شده',
            accepted: 'پذیرفته‌شده',
            pending: 'در انتظار',
            completed: 'تکمیل‌شده',
        },

        auth: {
            login: 'ورود به سامانه',
            email: 'ایمیل',
            password: 'رمز عبور',
            rememberMe: 'مرا به خاطر بسپار',
            forgotPassword: 'رمز عبور را فراموش کرده‌اید؟',
            logout: 'خروج',
        },

        errors: {
            general: 'خطایی رخ داده است.',
            required: 'تکمیل این فیلد الزامی است.',
            unauthorized: 'دسترسی غیرمجاز است.',
            notFound: 'اطلاعات موردنظر یافت نشد.',
        },
    },

    // ==========================================
    // English
    // ==========================================
    en: {
        app: {
            name: 'AI Risk Management Copilot',
            subtitle: 'Integrated Enterprise Risk Management System',
            version: 'Initial Product Release · 1.0',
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

        workspace: {
            activeOrganization: 'Active Organization',
            sampleOrganization: 'Sample Organization',
        },

        profile: {
            systemAdministrator: 'System Administrator',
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
            back: 'Back',
            next: 'Next',
            actions: 'Actions',
            details: 'Details',
            filter: 'Filter',
            export: 'Export',
        },

        dashboard: {
            title: 'Management Dashboard',
            description: 'Overview of organizational risks and performance',
            addRisk: 'Add New Risk',
            totalRisks: 'Total Risks',
            registeredRisks: 'Registered Risks',
            criticalRisks: 'Critical Risks',
            immediateAction: 'Requires Immediate Action',
            openActions: 'Open Actions',
            pendingActions: 'Pending Actions',
            effectiveControls: 'Effective Controls',
            controlEffectiveness: 'Control Effectiveness',
            importantRisks: 'Key Risks',
            viewAll: 'View All',
            actionStatus: 'Action Status',
            completed: 'Completed',
            inProgress: 'In Progress',
            notStarted: 'Not Started',
            aiAssistant: 'AI Risk Assistant',
            aiDescription: 'Intelligent analysis and recommendations will be enabled in subsequent stages.',
        },
        
        riskRegister: {
            title: 'Risk Register',
            description: 'View, search and manage organizational risks',
            addRisk: 'Add New Risk',
            total: 'Total Risks',
            allLevels: 'All Risk Levels',
            allStatuses: 'All Statuses',
            listTitle: 'Registered Risks',
            results: 'Results',
        },

        risk: {
            title: 'Risk Management',
            code: 'Risk ID',
            name: 'Risk Title',
            category: 'Category',
            score: 'Score',
            level: 'Risk Level',
            probability: 'Likelihood',
            impact: 'Impact',
            inherent: 'Inherent Risk',
            residual: 'Residual Risk',
            target: 'Target Risk',
            owner: 'Risk Owner',
            status: 'Status',
            treatment: 'Risk Treatment Plan',
        },

        riskLevels: {
            critical: 'Critical',
            high: 'High',
            medium: 'Medium',
            low: 'Low',
        },

        sampleRisks: {
            unauthorizedAccess: 'Unauthorized Access to Information',
            informationSecurity: 'Information Security',
            serviceDisruption: 'Disruption of Critical Services',
            businessContinuity: 'Business Continuity',
            vendorDependency: 'Vendor Dependency',
            operational: 'Operational',
            nonCompliance: 'Non-compliance with Requirements',
            compliance: 'Compliance',
        },

        status: {
            open: 'Open',
            inProgress: 'In Progress',
            closed: 'Closed',
            accepted: 'Accepted',
            pending: 'Pending',
            completed: 'Completed',
        },

        auth: {
            login: 'Sign In',
            email: 'Email',
            password: 'Password',
            rememberMe: 'Remember Me',
            forgotPassword: 'Forgot Password?',
            logout: 'Sign Out',
        },

        errors: {
            general: 'An error occurred.',
            required: 'This field is required.',
            unauthorized: 'Unauthorized access.',
            notFound: 'The requested information was not found.',
        },
    },
} as const
