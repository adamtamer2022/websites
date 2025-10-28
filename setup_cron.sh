#!/bin/bash

# سكريبت إعداد cron job لمراقبة مساحة التخزين
# يقوم بفحص المساحة كل 5 دقائق

echo "إعداد cron job لمراقبة مساحة التخزين..."

# الحصول على المسار الحالي
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PYTHON_SCRIPT="$SCRIPT_DIR/storage_monitor.py"
LOG_FILE="$SCRIPT_DIR/storage_monitor.log"

# التأكد من وجود الملف
if [ ! -f "$PYTHON_SCRIPT" ]; then
    echo "خطأ: لم يتم العثور على ملف storage_monitor.py"
    exit 1
fi

# إنشاء cron job (كل 5 دقائق)
CRON_JOB="*/5 * * * * /usr/bin/python3.11 $PYTHON_SCRIPT >> $LOG_FILE 2>&1"

# إضافة cron job
(crontab -l 2>/dev/null; echo "$CRON_JOB") | crontab -

echo "تم إعداد cron job بنجاح!"
echo "سيتم فحص المساحة كل 5 دقائق"
echo "ملف السجل: $LOG_FILE"
echo ""
echo "لعرض cron jobs الحالية:"
echo "crontab -l"
echo ""
echo "لحذف cron job:"
echo "crontab -e"
echo ""
echo "لعرض سجل التشغيل:"
echo "tail -f $LOG_FILE"

