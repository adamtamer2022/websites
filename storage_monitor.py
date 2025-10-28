#!/usr/bin/env python3
"""
نظام مراقبة مساحة التخزين لخادم InfinityFree
يراقب المساحة المستخدمة من 5 جيجا ويرسل إشعارات Telegram
"""

import os
import json
import time
import requests
from datetime import datetime

# إعدادات النظام
MAX_STORAGE_BYTES = 5 * 1024 * 1024 * 1024  # 5 جيجا بالبايت
STORAGE_LOG_FILE = os.path.join(os.path.dirname(__file__), 'storage_log.json')
ROOT_PATH = '/var/www/html/main-files'  # مسار المجلد الرئيسي (للاختبار)

# للاختبار في البيئة الحالية
if not os.path.exists(ROOT_PATH):
    ROOT_PATH = '/home/ubuntu'  # استخدام مجلد المنزل للاختبار

def calculate_directory_size(directory):
    """حساب حجم مجلد بشكل تكراري"""
    total_size = 0
    
    if not os.path.isdir(directory):
        return 0
    
    try:
        for dirpath, dirnames, filenames in os.walk(directory):
            for filename in filenames:
                filepath = os.path.join(dirpath, filename)
                try:
                    if os.path.isfile(filepath):
                        total_size += os.path.getsize(filepath)
                except (OSError, IOError):
                    continue
    except Exception as e:
        print(f"خطأ في حساب حجم المجلد: {e}")
        return 0
    
    return total_size

def format_bytes(bytes_value, precision=2):
    """تحويل البايتات إلى وحدات قابلة للقراءة"""
    units = ['B', 'KB', 'MB', 'GB', 'TB']
    
    for i, unit in enumerate(units):
        if bytes_value < 1024 or i == len(units) - 1:
            return f"{round(bytes_value, precision)} {unit}"
        bytes_value /= 1024
    
    return f"{round(bytes_value, precision)} {units[-1]}"

def get_current_storage_info():
    """الحصول على معلومات المساحة الحالية"""
    used_bytes = calculate_directory_size(ROOT_PATH)
    remaining_bytes = max(0, MAX_STORAGE_BYTES - used_bytes)
    usage_percentage = (used_bytes / MAX_STORAGE_BYTES) * 100
    
    return {
        'used_bytes': used_bytes,
        'used_formatted': format_bytes(used_bytes),
        'remaining_bytes': remaining_bytes,
        'remaining_formatted': format_bytes(remaining_bytes),
        'total_bytes': MAX_STORAGE_BYTES,
        'total_formatted': format_bytes(MAX_STORAGE_BYTES),
        'usage_percentage': round(usage_percentage, 2),
        'used_gb': round(used_bytes / (1024 * 1024 * 1024), 2),
        'timestamp': int(time.time())
    }

def get_last_storage_log():
    """قراءة آخر حالة مسجلة"""
    if not os.path.exists(STORAGE_LOG_FILE):
        return None
    
    try:
        with open(STORAGE_LOG_FILE, 'r', encoding='utf-8') as f:
            return json.load(f)
    except (json.JSONDecodeError, IOError):
        return None

def save_storage_log(storage_info):
    """حفظ حالة المساحة الحالية"""
    log_data = {
        'storage_info': storage_info,
        'last_notification_gb': get_last_notification_gb(),
        'updated_at': datetime.now().strftime('%Y-%m-%d %H:%M:%S')
    }
    
    try:
        with open(STORAGE_LOG_FILE, 'w', encoding='utf-8') as f:
            json.dump(log_data, f, ensure_ascii=False, indent=2)
        return True
    except IOError:
        return False

def get_last_notification_gb():
    """الحصول على آخر جيجا تم إرسال إشعار عنه"""
    log = get_last_storage_log()
    if log and 'last_notification_gb' in log:
        return log['last_notification_gb']
    return 0

def update_last_notification_gb(gb):
    """تحديث آخر جيجا تم إرسال إشعار عنه"""
    log = get_last_storage_log() or {}
    log['last_notification_gb'] = gb
    log['updated_at'] = datetime.now().strftime('%Y-%m-%d %H:%M:%S')
    
    try:
        with open(STORAGE_LOG_FILE, 'w', encoding='utf-8') as f:
            json.dump(log, f, ensure_ascii=False, indent=2)
        return True
    except IOError:
        return False

def should_send_notification(current_gb):
    """التحقق من ضرورة إرسال إشعار"""
    last_notification_gb = get_last_notification_gb()
    current_gb_floor = int(current_gb)
    
    # إرسال إشعار إذا تجاوزنا جيجا جديد
    return current_gb_floor > last_notification_gb

def send_telegram_message(message, inline_keyboard=None):
    """إرسال رسالة Telegram"""
    webhook_url = "https://script.google.com/macros/s/AKfycbxDWLEDyJ9cXSa0hrk74RWo3ZjS6m0-9pXoeNrJoJ43BBIYItya1TNFVfB6JV7p8U_4vw/exec"
    
    data = {
        'message': message,
        'keyboard': inline_keyboard
    }
    
    try:
        response = requests.post(
            webhook_url,
            json=data,
            headers={'Content-Type': 'application/json'},
            timeout=30
        )
        return response.status_code == 200
    except requests.RequestException as e:
        print(f"خطأ في إرسال رسالة Telegram: {e}")
        return False

def create_progress_bar(percentage, length=10):
    """إنشاء شريط تقدم بصري"""
    filled = round((percentage / 100) * length)
    empty = length - filled
    
    bar = '█' * filled + '░' * empty
    return f"{bar} {percentage}%"

def send_storage_notification(storage_info):
    """إرسال إشعار مساحة التخزين"""
    used_gb = storage_info['used_gb']
    current_gb_floor = int(used_gb)
    
    if not should_send_notification(used_gb):
        return False
    
    # إنشاء رسالة الإشعار
    message = "🚨 <b>تنبيه مساحة التخزين</b> 🚨\n\n"
    message += f"📊 <b>تم تجاوز {current_gb_floor} جيجابايت!</b>\n\n"
    message += f"📈 <b>المساحة المستخدمة:</b> {storage_info['used_formatted']} ({storage_info['usage_percentage']}%)\n"
    message += f"📉 <b>المساحة المتبقية:</b> {storage_info['remaining_formatted']}\n"
    message += f"💾 <b>إجمالي المساحة:</b> {storage_info['total_formatted']}\n\n"
    message += f"⏰ <b>وقت الفحص:</b> {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}\n"
    
    # إضافة شريط تقدم بصري
    progress_bar = create_progress_bar(storage_info['usage_percentage'])
    message += f"\n📊 {progress_bar}"
    
    # إرسال الرسالة
    result = send_telegram_message(message)
    
    if result:
        # تحديث آخر إشعار تم إرساله
        update_last_notification_gb(current_gb_floor)
        return True
    
    return False

def monitor_storage():
    """دالة المراقبة الرئيسية"""
    try:
        # الحصول على معلومات المساحة الحالية
        current_info = get_current_storage_info()
        
        # حفظ المعلومات في السجل
        save_storage_log(current_info)
        
        # التحقق من ضرورة إرسال إشعار
        if should_send_notification(current_info['used_gb']):
            notification_sent = send_storage_notification(current_info)
            
            if notification_sent:
                print(f"تم إرسال إشعار للجيجا رقم {int(current_info['used_gb'])}")
            else:
                print("فشل في إرسال الإشعار")
        else:
            print(f"لا حاجة لإرسال إشعار. المساحة المستخدمة: {current_info['used_formatted']}")
        
        return current_info
        
    except Exception as e:
        print(f"خطأ في مراقبة المساحة: {e}")
        return False

def main():
    """الدالة الرئيسية"""
    print("بدء مراقبة مساحة التخزين...")
    print(f"مسار المراقبة: {ROOT_PATH}")
    
    result = monitor_storage()
    
    if result:
        print("تم الانتهاء من المراقبة بنجاح")
        print(f"المساحة المستخدمة: {result['used_formatted']}")
        print(f"المساحة المتبقية: {result['remaining_formatted']}")
        print(f"نسبة الاستخدام: {result['usage_percentage']}%")
    else:
        print("حدث خطأ أثناء المراقبة")

if __name__ == "__main__":
    main()

