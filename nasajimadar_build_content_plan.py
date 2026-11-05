import json
import re
from collections import Counter, defaultdict
from pathlib import Path

from openpyxl import Workbook, load_workbook
from openpyxl.styles import Alignment, Font, PatternFill
from openpyxl.utils import get_column_letter
from openpyxl.worksheet.datavalidation import DataValidation
from openpyxl.worksheet.hyperlink import Hyperlink

ROOT = Path(__file__).resolve().parent
OUT = ROOT / 'Nasaji-Madar-SEO-Content-Plan.xlsx'
DOMAIN = 'https://nasajimadar.ir'
PERF = 'https://support.google.com/webmasters/answer/7576553?hl=en'
FDA = 'https://www.fda.gov/medical-devices/personal-protective-equipment-infection-control/'
PAGES = {
    'MED': ('کاتالوگ پارچه بیمارستانی', '/medical-fabrics/'), 'CONTACT': ('تماس و استعلام عمده', '/contact-us/'),
    'SCR': ('پارچه اسکراب و روپوش پزشکی', '/fabric/medical-scrub-gown-fabric/'), 'TET': ('تترون بیمارستانی', '/fabric/hospital-tetron/'),
    'TER': ('ترگال بیمارستانی', '/fabric/hospital-tergal/'), 'TW': ('کجراه بیمارستانی', '/fabric/hospital-twill/'),
    'CF': ('فلامنت پنبه بیمارستانی', '/fabric/cotton-filament/'), 'FF': ('فلامنت فلامنت بیمارستانی', '/fabric/filament-filament/'),
    'POLY': ('پلی‌استر پنبه پزشکی', '/fabric/medical-polycotton/'), 'BED': ('پارچه ملحفه بیمارستانی', '/fabric/hospital-bedding-fabric/'),
    'PAT': ('پارچه لباس بیمار و همراه', '/fabric/patient-gown-fabric/'), 'DIS': ('پارچه محصولات یکبارمصرف', '/fabric/disposable-medical-fabric/'),
    'SB': ('اسپان‌باند پزشکی', '/fabric/medical-spunbond/'), 'SMS': ('SMS، SMMS و SMMMS پزشکی', '/fabric/medical-sms-smms/'),
    'LAM': ('پارچه ضدآب و لمینت پزشکی', '/fabric/coated-laminated-medical/'), 'SG': ('پارچه گان و شان جراحی', '/fabric/surgical-gown-drape-fabric/'),
    'ABS': ('پارچه جاذب و تنظیف پزشکی', '/fabric/medical-absorbent-cleaning-fabrics/'), 'SL': ('اسپان‌لیس پزشکی', '/fabric/medical-spunlace/'),
    'MASK': ('پارچه فیلتراسیون ماسک', '/fabric/medical-mask-filtration-fabric/'), 'MEL': ('ملت‌بلون پزشکی', '/fabric/medical-meltblown/'),
    'CUT': ('برش سفارشی پارچه', '/services/custom-fabric-cutting/'), 'PRINT': ('چاپ روی پارچه', '/services/fabric-printing/'),
    'DYE': ('رنگرزی پارچه', '/services/fabric-dyeing/'), 'WORK': ('پارچه لباس کار', '/fabric/workwear-fabric/'),
    'SCHOOL': ('پارچه فرم مدارس', '/fabric/school-uniform-fabric/'), 'PRAYER': ('پارچه چادر نماز و جشن تکلیف', '/fabric/prayer-chador-jashn-taklif-fabric/'),
    'SPORT': ('پارچه ورزشی و کشی', '/fabric/sports-stretch-fabric/'),
}
CLUSTERS = {
    'A': ('خرید عمده و تدارکات', 'تدارکات، مدیر خرید و تولیدی', 'MED', 'فرم استعلام، انتخاب واحد خرید و الگوی سفارش تکراری'),
    'B': ('اسکراب و روپوش', 'تولیدی اسکراب، مدیر کلینیک', 'SCR', 'مقایسه نمونه واقعی، متراژ و سفارش فرم'),
    'C': ('شناخت پارچه‌های بافته', 'خریدار پارچه و مسئول تولید', 'TET', 'تفکیک بافت، وزن، ترکیب و کاربرد'),
    'D': ('ملحفه، محافظ و لباس بیمار', 'تدارکات، رختشوی‌خانه و تولیدی', 'BED', 'محاسبه متراژ، پرت و هزینه هر بار مصرف'),
    'E': ('اسپان‌باند و یکبارمصرف', 'تولیدی ملزومات و مسئول خرید', 'SB', 'انتخاب ساختار و گرماژ و کنترل رول'),
    'F': ('گان، شان و لمینت پزشکی', 'مدیر خرید و کارشناس فنی تولید', 'SG', 'مقایسه ساختار و خواندن دامنه گزارش آزمون'),
    'G': ('فیلتراسیون، جاذب و تنظیف', 'کارشناس تأمین و کنترل کیفیت', 'SL', 'مشخصات فیلتراسیون و انتخاب تنظیف با داده'),
    'H': ('کنترل کیفیت پارچه', 'کارشناس کنترل کیفیت و تولیدی', 'MED', 'آزمون نمونه، کنترل تحویل و رهگیری بچ'),
    'I': ('چاپ، رنگرزی و برش', 'کارگاه، طراح فرم و سفارش‌دهنده', 'CUT', 'فایل سفارش، نمونه‌گیری و تأیید پیش از تیراژ'),
    'J': ('فرم مدارس، لباس کار و ورزشی', 'مدرسه، تولیدی و مدیر خرید فرم', 'SCHOOL', 'موضوعات مکمل بر اساس فصل سفارش و موجودی'),
}
FORMATS = {'check': 'چک‌لیست تصویری', 'compare': 'راهنمای مقایسه', 'calc': 'راهنما با مثال محاسبه', 'table': 'راهنما با جدول انتخاب', 'explain': 'راهنمای فنی', 'template': 'فرم و نمونه قابل کپی'}
INTENTS = {'C': 'بررسی پیش از خرید', 'T': 'آموزشی / فنی'}

# Source observations record what was seen on the specific public page.
SOURCES = [
    ('رقیب مستقیم', 'شایسته فابریک', 'پارچه بیمارستانی', 'کاتالوگ تترون، اسکراب، اسپان‌باند و گان با استعلام تلفنی.', 'انتخاب بر اساس کاربرد و مقایسه با واحد فروش یکسان.', '۱، ۲، ۴، ۸', 'https://shayestefabric.ir/product-category/hospital-cloth/'),
    ('رقیب مستقیم', 'آراس نساج', 'کجراه بیمارستانی', 'عرض، طول طاقه و گرماژ اعلام‌شده همراه با ویژگی‌های شست‌وشو.', 'همراه کردن واحد دقیق وزن و شرایط آزمون شست‌وشو با نمونه‌ها.', '۵، ۲۲، ۴۹', 'https://arastex.ir/product/hospital-kajrah/'),
    ('رقیب مستقیم', 'مستر پارچه', 'پارچه اسکراب بیمارستانی', 'نمونه محصول اسکراب ۲۳۰ گرم، استعلام و پیوند درخواست کالیته.', 'مقایسه سه جنس واقعی با جدول انتخاب و کالیته مربوط به هر گزینه.', '۲، ۱۷، ۲۱، ۳۰', 'https://mesterparcheh.ir/product-category/medical-fabric/scrub/'),
    ('بازارگاه', 'لموتکس', 'خرید عمده پارچه بیمارستانی', 'عرض و گرماژ نمونه‌های اسپان‌باند و پیشنهاد ارسال نمونه و پیش‌فاکتور.', 'فرم چندردیفه استعلام با کاربرد، کد محصول و نیاز به چاپ یا برش.', '۱، ۴، ۲۸، ۴۶', 'https://lemotex.com/shop/fabric/application/a-hospital-r-1'),
    ('رقیب مستقیم', 'پارادا / Hospitali', 'تترون بیمارستانی سه متر', 'مقایسه عرض ۱۵۰ و ۳۰۰ و درج قیمت‌های مربوط به ۱۴۰۳.', 'مقایسه پرت با ابعاد تخت واقعی و پیوند به خدمت برش.', '۳، ۱۳، ۴۱', 'https://hospitali.ir/قیمت-پارچه-تترون-بیمارستانی-عرض-سه-متر/'),
    ('رقیب تخصصی', 'بی‌ام رهاورد', 'تفاوت SMS و SMMS', 'مقایسه ساختار SMS، SMMS و SSMMS و اشاره به TDS و آزمون مقاومت مایع.', 'جدول گریدهای سبد خودمان با نام‌گذاری دقیق تأمین‌کننده و گزارش آزمون مرتبط.', '۶، ۹، ۲۵، ۷۹', 'https://bmrahavard.com/تفاوت-پارچه-اس-ام-اس-و-اس-ام-ام-اس/'),
    ('رقیب موضوعی', 'میلاد فابریک', 'پارچه تنظیف پوشکی', 'انواع تنظیف کتابی، رولی، زنبوری و رنگ‌شده همراه با عرض، الیاف و وزن.', 'مقایسه ریزش پرز، جذب و استحکام خیس در زمینه کاربرد تعریف‌شده.', '۱۵، ۵۳، ۷۱، ۸۰', 'https://miladfabric.ir/پوشکی/'),
    ('سایت خودمان', 'نساجی مادر', 'وبلاگ', 'بخش آخرین مطالب در دریافت عمومی پیام «هیچ داده ای یافت نشد» داشت.', 'بعد از اولین انتشار، آرشیو، لینک مطلب و نقشه نوشته‌ها را بررسی کنید.', 'اجرای هفته اول', DOMAIN + '/blog/'),
    ('سایت خودمان', 'نساجی مادر', 'نقشه سایت', 'سه زیرنقشه صفحات، محصولات و دسته محصولات قابل مشاهده بود.', 'پس از انتشار چند نوشته، نمایش آن‌ها در زیرنقشه و وضعیت Indexing را بررسی کنید.', 'اجرای هفته اول', DOMAIN + '/sitemap_index.xml'),
    ('سایت خودمان', 'نساجی مادر', 'زیرنقشه دسته‌های محصول', '۲۳ دسته محصول از جمله اسکراب، ملحفه، پارچه پزشکی و دسته‌های مکمل.', 'کلیدواژه‌های خرید را به دسته مناسب وصل کنید و مقاله‌ها را بر تصمیم کاربردی متمرکز کنید.', 'نقشه صفحات', DOMAIN + '/product_cat-sitemap.xml'),
    ('سایت خودمان', 'نساجی مادر', 'فهرست عمومی محصولات', '۵۲ صفحه محصول در فهرست عمومی محصولات مشاهده شد.', 'تعداد و مشخصات موجودی فروش را در زمان انتشار از تیم فروش بگیرید.', 'ارزیابی سبد محصول', DOMAIN + '/product-sitemap.xml'),
    ('سایت خودمان', 'نساجی مادر', 'خدمات', 'برش، چاپ و رنگرزی برای سفارش عمده و سازمانی.', 'الگو، فایل چاپ و تأیید نمونه رنگ را با مثال واقعی به صفحات خدمت وصل کنید.', '۱۶، ۱۹، ۲۹، ۴۷', DOMAIN + '/services/'),
    ('مرجع فنی', 'FDA', 'راهنمای گان پزشکی', 'کاربری، برچسب و دامنه طبقه‌بندی AAMI PB70 در چارچوب آمریکا.', 'تفسیر آزمون و مدارک با ذکر چارچوب و بررسی الزامات بازار مقصد.', '۹، ۲۵، ۴۳، ۶۱، ۷۹، ۸۸', FDA + 'medical-gowns'),
    ('مرجع فنی', 'FDA', 'مرور دسته‌های ماسک و رسپیراتور', 'راهنمای تفاوت دسته‌های محصول نهایی و کاربرد ادعاشده.', 'بررسی جداگانه استاندارد آزمون عملکرد و مشخصات رول.', '۲۶، ۳۵، ۶۲، ۸۹', FDA + 'n95-respirators-surgical-masks-face-masks-and-barrier-face-coverings'),
    ('مرجع سئو', 'Google', 'گزارش عملکرد Search Console', 'راهنمای متریک‌ها و ابعاد Query و Page در گزارش عملکرد.', 'استخراج خط پایه و بازنگری اولویت با داده اختصاصی سایت.', 'شیت سرچ کنسول', PERF),
]

CHECKS = [
    ('پارچه بیمارستانی + خرید، قیمت و عمده', 'MED', 'راهنمای پیش از خرید، قیمت‌گذاری و فرم استعلام', '۱، ۸، ۲۸، ۳۷', 'کاتالوگ مالک نیت معامله بماند. مقاله ۱ چک‌لیست، ۸ محاسبه قیمت، ۲۸ قالب فرم و ۳۷ انتخاب واحد سفارش را پاسخ دهد.'),
    ('خرید پارچه بیمارستانی در اصفهان', 'CONTACT', 'آمادگی برای مراجعه و مشاهده کالیته', '۲۰', 'آدرس و ساعات را از صفحه تماس و فروش تأیید کنید. اگر قصد غالب جست‌وجو ناوبری است، مطلب را به بخش راهنمای همان صفحه تبدیل کنید.'),
    ('پارچه اسکراب و روپوش پزشکی', 'SCR', 'مقایسه نمونه بر اساس کاربرد و الگو', '۲، ۱۱، ۱۷، ۲۱، ۳۰، ۳۹', 'صفحه دسته مالک عبارت عمومی محصول باشد. مقاله ۲ مرجع مقایسه، ۱۱ محاسبه متراژ و ۱۷ راهنمای خاص دندانپزشکی باشد. هم‌پوشانی احتمالی ۱۷ و ۳۹ را با نتایج جست‌وجو بررسی کنید.'),
    ('انواع پارچه تترون، ترگال و فلامنت', 'TET', 'مقایسه بر مبنای مشخصه و کاربرد', '۵، ۱۲، ۲۲، ۲۳، ۴۰، ۵۸', 'مقاله ۵ مقایسه دو خانواده بافت، ۲۲ تفکیک ترگال ساده و کجراه، و ۲۳ تصمیم ملحفه بر اساس دو نمونه را پوشش دهد.'),
    ('پارچه ملحفه بیمارستانی', 'BED', 'عرض، تجمیع هزینه و متراژ ملحفه کش‌دار', '۳، ۱۳، ۲۳، ۴۱، ۵۰', 'مقاله ۳ درباره بهره‌وری عرض، ۱۳ درباره هزینه هر استفاده و ۴۱ درباره الگوی کش‌دار بماند. راهنمای خرید و گزینه‌های موجود در دسته حفظ شوند.'),
    ('پارچه لباس بیمار', 'PAT', 'انتخاب جنس، شکل مصرف و الگوی تیراژ', '۷، ۳۲، ۵۹، ۷۷', 'مقاله ۷ لباس قابل شست‌وشو را مقایسه کند و ۳۲ انتخاب بین یکبارمصرف و چندبارمصرف را. اگر صفحه غالب در هر دو یکی بود، ادغام را بررسی کنید.'),
    ('اسپان‌باند پزشکی و ساختارهای چندلایه', 'SB', 'انتخاب GSM، تفاوت خانواده‌ها و مقایسه S/SS/SSS', '۴، ۶، ۱۴، ۲۴، ۳۳', 'مقاله ۴ روی وزن، ۱۴ روی مقایسه دو خانواده و ۲۴ روی محصولات S/SS/SSS بماند. مقاله ۶ مختص مقایسه خانواده SMS باشد.'),
    ('پارچه گان، شان و محافظت', 'SG', 'نیاز خرید، سطح آزمون، کاربرد و اعتبار گزارش', '۹، ۲۵، ۴۳، ۶۱، ۷۹، ۸۸', 'مدرک متریال را با مدرک محصول نهایی تطبیق دهید. موضوع ۹ مشخصات استعلام و موضوع ۷۹ اعتبارسنجی گزارش دریافتی را پوشش دهد.'),
    ('ملت‌بلون و پارچه فیلتراسیون ماسک', 'MEL', 'نقش لایه، متریک آزمون، دیتاشیت و انبارداری', '۲۶، ۳۵، ۶۲، ۸۹', 'دسته‌های ملت‌بلون و فیلتراسیون همان دو محصول را نمایش می‌دهند. قبل از تصمیم درباره URL اصلی، برای عبارت‌های مشترک نمایش هر دو صفحه و هدف جست‌وجو را بررسی کنید.'),
    ('پارچه لمینت پزشکی', 'LAM', 'مقایسه پوشش، QC، محافظ تشک و تفسیر گزارش', '۳۴، ۵۲، ۶۸، ۷۰', 'نمونه را با مشخصات گرید و سند آزمون معرفی کنید. دسته محصول مرجع انتخاب تجاری گریدها باشد.'),
    ('چاپ روی پارچه', 'PRINT', 'فایل لوگو، تأیید تترون چاپی، راپورت و نمونه رنگ', '۱۹، ۳۸، ۷۴، ۹۱', 'صفحه خدمت مالک سفارش باشد. برای هر مقاله یک خطای سفارش و یک دارایی مستقل مثل فایل نمونه، تصویر راپورت یا عکس تطبیق رنگ تعریف کنید.'),
    ('رنگرزی پارچه', 'DYE', 'ارسال مرجع رنگ و تأیید نمونه رنگ', '۲۹، ۵۶، ۸۳', 'راهنمای ۲۹ آماده‌سازی سفارش، ۵۶ انتخاب خدمت و ۸۳ کنترل نمونه تأییدی باشد.'),
    ('محصولات یکبارمصرف و گان و شان', 'DIS', 'مقایسه کاربردهای یکبارمصرف در کنار مدارک گان و شان', '۹، ۱۴، ۲۴، ۴۲، ۵۱', '۷ محصول گان و شان در دسته یکبارمصرف هم دیده می‌شوند. دسته گان و شان را با کاربرد و اسناد محصول نهایی متمایز کنید.'),
    ('اسکراب، لباس کار و فرم مدارس', 'SCHOOL', 'نمونه و معیار ویژه هر مصرف', '۲، ۲۱، ۹۳، ۹۵، ۹۷', 'چند محصول ترگال و کجراه در هر سه دسته حضور دارند. برای دسته‌ها مثال و معیار متمایز بگذارید و محصول مشترک را به یک صفحه پیوند دهید.'),
    ('تترون سه متری و چادر جشن تکلیف', 'PRAYER', 'راهنمای پارچه چادر و متراژ سفارش گروهی', '۳، ۹۸، ۹۹', 'دو محصول چادر و تترون سه‌متری در دسته چادر حضور دارند. زاویه ملحفه مقاله ۳ و زاویه سفارش مدرسه ۹۸ و ۹۹ جدا تمرکز دارند.'),
    ('برش سفارشی پارچه', 'CUT', 'محاسبه پرت، فایل الگو و تلرانس تحویل', '۱۶، ۴۷، ۶۵', 'صفحه خدمت مالک سفارش باشد. به ترتیب عدد پرت، ورودی فایل و معیار پذیرش را در وبلاگ باز کنید.'),
]

INK, NAVY, TEAL = '20334B', '162A42', '007A70'
MUTED, BAND, LINK = '50647B', 'F0F6FA', '006B83'
WHITE = 'FFFFFF'


def fill(color):
    return PatternFill('solid', fgColor=color)


def format_cell(cell, bg, bold=False, color=INK, size=11, align='right'):
    cell.fill = fill(bg)
    cell.font = Font(name='Tahoma', size=size, color=color, bold=bold)
    cell.alignment = Alignment(horizontal=align, vertical='center', wrap_text=True, readingOrder=2 if align == 'right' else 0)


def hyperlink(cell, label, target):
    cell.value = label
    cell.hyperlink = Hyperlink(ref=cell.coordinate, location=target[1:], display=label) if target.startswith('#') else target
    cell.font = Font(name='Tahoma', size=10, bold=True, color=LINK, underline='single')


def page_link(cell, code):
    name, path = PAGES[code]
    hyperlink(cell, name, DOMAIN + path)


def add_sheet(book, name, title, caption, headers, widths, color=TEAL):
    sheet = book.create_sheet(name)
    sheet.sheet_view.rightToLeft = True
    sheet.sheet_view.showGridLines = False
    sheet.sheet_view.zoomScale = 90
    sheet.sheet_properties.tabColor = color
    cols = len(headers)
    for row, text, bg, fg, height, size in [(1, title, NAVY, WHITE, 37, 17), (2, caption, BAND, MUTED, 37, 11)]:
        sheet.merge_cells(start_row=row, start_column=1, end_row=row, end_column=cols)
        sheet.cell(row, 1, text)
        format_cell(sheet.cell(row, 1), bg, row == 1, fg, size)
        sheet.row_dimensions[row].height = height
    sheet.row_dimensions[3].height = 8
    sheet.row_dimensions[4].height = 29
    for column, (label, width) in enumerate(zip(headers, widths, strict=True), 1):
        sheet.column_dimensions[get_column_letter(column)].width = width
        format_cell(sheet.cell(4, column, label), color, True, WHITE, 10)
    sheet.freeze_panes = 'A5'
    return sheet


def add_row(sheet, values, height=48, centered=()):
    row = sheet.max_row + 1
    sheet.row_dimensions[row].height = height
    for index, value in enumerate(values, 1):
        cell = sheet.cell(row, index, value.replace('؛', ' –') if isinstance(value, str) else value)
        format_cell(cell, WHITE if row % 2 else BAND, align='center' if index in centered else 'right')
    return row


def set_filter(sheet):
    sheet.auto_filter.ref = f'A4:{get_column_letter(sheet.max_column)}{sheet.max_row}'


def normalized(text):
    return re.sub(r'[^\w]+', '', text.translate(str.maketrans('يكى', 'یکی')).casefold(), flags=re.UNICODE)


def load_topics():
    content = '\n'.join((ROOT / f'nasajimadar_topics_{part}.txt').read_text(encoding='utf-8-sig').strip() for part in 'ab')
    topics = [tuple(x.strip() for x in line.split('|')) for line in content.splitlines() if line.strip()]
    assert len(topics) == 100 and all(len(row) == 9 and all(row) for row in topics)
    for col in [4, 6, 8]:
        assert len({normalized(row[col]) for row in topics}) == 100
    return topics


def row_cta(cluster, dest):
    if dest in ('CUT', 'DYE', 'PRINT'):
        return 'ارسال مشخصات پروژه برای بررسی و پیش‌فاکتور'
    if cluster == 'A':
        return 'ارسال کد، مقدار و شهر مقصد برای استعلام عمده'
    if cluster in ('F', 'G', 'H'):
        return 'درخواست برگه فنی یا گزارش مرتبط با کد محصول'
    return 'درخواست کالیته یا استعلام کد انتخاب‌شده'


def build_workbook(topics):
    workbook = Workbook()
    workbook.remove(workbook.active)
    workbook.properties.title = '۱۰۰ موضوع و تقویم محتوای نساجی مادر'
    workbook.properties.subject = 'تقویم انتشار و تحلیل رقبا برای پارچه بیمارستانی و سفارش عمده'
    home = add_sheet(workbook, 'شروع', 'تقویم محتوای نساجی مادر', '۱۰۰ موضوع مقاله  |  ۱۰ خوشه  |  ۲۵ هفته پیشنهادی  |  بررسی عمومی در ۲۷ نوامبر ۲۰۲۶', ['بخش', 'راهنمای استفاده', 'مقصد'], [31, 111, 31])
    main = add_sheet(workbook, '۱۰۰ موضوع', '۱۰۰ عنوان مقاله در ترتیب پیشنهادی انتشار', 'هر هفته ۴ مقاله. شناسه مقاله در شیت بریف ثابت است. اولویت‌ها برآورد تحریریه‌اند و با داده سرچ کنسول و فروش قابل بازبینی هستند.', ['شناسه', 'هفته', 'اولویت', 'عنوان پیشنهادی مقاله', 'کلیدواژه اصلی', 'عبارت‌های مکمل', 'هدف جست‌وجو', 'خوشه', 'مخاطب اصلی', 'صفحه مقصد در سایت', 'وضعیت'], [8, 8, 16, 59, 32, 39, 20, 27, 30, 28, 16])
    brief = add_sheet(workbook, 'بریف نگارش', 'بریف اجرایی و لینک‌سازی مقاله‌ها', 'شناسه‌ها با شیت ۱۰۰ موضوع مشترک‌اند. پیوند به مقاله هم‌خوشه پس از انتشار آن اضافه شود. اسلاگ‌ها پیشنهادی هستند و ساختار URL را وردپرس تعیین می‌کند.', ['شناسه', 'عنوان مقاله', 'قالب مقاله', 'زاویه و خروجی برای نویسنده', 'صفحه مقصد اصلی', 'پیوند داخلی مکمل', 'مقاله‌های هم‌خوشه', 'دعوت به اقدام', 'اسلاگ پیشنهادی'], [8, 51, 24, 76, 29, 30, 19, 45, 48])
    research = add_sheet(workbook, 'رقبا و منابع', 'صفحات بررسی‌شده رقبا و منابع', 'تطبیق بر اساس صفحات عمومی در ۲۷ نوامبر ۲۰۲۶. شناسه‌ها کاربرد پیشنهادی منبع در برنامه محتوا را نشان می‌دهند.', ['نوع منبع', 'نام مرجع', 'صفحه', 'مشاهده در صفحه', 'فرصت یا کاربرد در برنامه', 'شناسه یا بخش', 'پیوند منبع'], [22, 25, 36, 56, 66, 22, 21], '256886')
    suggest = add_sheet(workbook, 'پیشنهادهای گوگل', 'پیشنهادهای جست‌وجوی فارسی گوگل', 'نمونه‌گیری از ۱۴ عبارت با زبان فارسی. پیشنهادها به زمان و محیط وابسته‌اند. برای اعتبارسنجی تقاضا به داده سرچ کنسول یا ابزار حجم جست‌وجو رجوع کنید.', ['عبارت پایه', 'پیشنهادهای مشاهده‌شده', 'کاربرد در برنامه', 'پیوند نمونه'], [35, 98, 62, 20], '256886')
    overlap = add_sheet(workbook, 'نقشه صفحات', 'نقشه خوشه‌ها و مدیریت هم‌پوشانی', 'ابتدا صفحه مقصد و نیت خرید را مشخص کنید. موضوعات مشابه را با مقایسه نیت، محتوای موجود و داده Query × Page بازنگری کنید.', ['عبارت یا خوشه', 'صفحه مقصد', 'زاویه مقاله', 'شناسه‌ها', 'تصمیم و نکته اجرایی'], [37, 34, 44, 27, 86], '256886')
    gsc = add_sheet(workbook, 'سرچ کنسول', 'خط پایه و بازنگری اولویت با سرچ کنسول', 'داده خصوصی برای این بررسی در دسترس نبود. مراحل زیر برای پروژه nasajimadar.ir و همین تقویم تنظیم شده‌اند.', ['مرحله', 'اقدام', 'معیار تصمیم', 'پیوند'], [28, 66, 73, 20], '256886')

    home_actions = [
        ('باز کردن تقویم', '۲۰ موضوع اول برای پنج هفته شروع. فیلتر هفته، خوشه یا وضعیت را برای تخصیص کار به نویسنده به کار ببرید.', '۱۰۰ موضوع'),
        ('نوشتن مقاله', 'با شناسه، بریف را پیدا کنید. برای هر مطلب یک دارایی کاربردی آماده کنید، مانند عکس نمونه، جدول مشخصات، فرم یا محاسبه قابل بازبینی.', 'بریف نگارش'),
        ('بررسی شواهد بازار', '۷ صفحه رقیب و بازارگاه، متن نمونه، فرصت پیشنهادی و شماره مقاله‌های مرتبط را مرور کنید.', 'رقبا و منابع'),
        ('اعتبارسنجی زبان جست‌وجو', '۱۴ عبارت پایه و پیشنهادهای گوگل به انتخاب واژگان کمک می‌کنند. برای هر تیتر، قصد جست‌وجو را هم بررسی کنید.', 'پیشنهادهای گوگل'),
        ('بررسی صفحه مقصد', 'بعد از انتشار، از مقاله به دسته یا خدمت مرتبط لینک دهید. پیوند برگشتی از دسته به راهنمای کاربردی را در جای مناسب قرار دهید.', 'نقشه صفحات'),
        ('ثبت داده و بازنگری', 'با خروجی گزارش عملکرد، اولویت‌ها را بر مبنای نمایش، کلیک و صفحه‌ای که برای عبارت دیده می‌شود دوباره تنظیم کنید.', 'سرچ کنسول'),
        ('مخاطب و سهم پوشش', 'فرض برنامه، فروش عمده به تولیدی‌ها و مراکز درمانی است. ۹۲ موضوع به حوزه اصلی یا خدمات مرتبط و ۸ موضوع به دسته‌های مکمل اختصاص دارد.', '۱۰۰ موضوع'),
        ('ریتم انتشار', 'هفته‌های ۱ تا ۵ تمرکز بر استعلام و انتخاب محصول. هفته‌های ۶ تا ۱۵ توسعه خوشه‌ها. هفته‌های ۱۶ تا ۲۵ موضوعات تخصصی و مکمل مطابق ظرفیت و فصل سفارش.', '۱۰۰ موضوع'),
        ('پیش از هفته اول', 'آدرس وبلاگ، نمایش آرشیو، جای لینک وبلاگ و صفحه تماس را بعد از انتشار نخست بررسی کنید. در GSC نمایش مقاله در نقشه سایت و URL Inspection را ثبت کنید.', DOMAIN + '/blog/'),
        ('بازبینی فنی و تجاری', 'برای گان، شان، ماسک و ادعای حفاظتی از گزارش آزمون همان گرید یا مدل استفاده کنید. قیمت، حداقل سفارش، عرض و موجودی را با فروش و تاریخ اعتبار تأیید کنید.', DOMAIN + '/contact-us/'),
        ('پایش پس از انتشار', 'در روز ۲۸ و ۵۶ برای هر مقاله نمایش، کلیک و صفحه رتبه‌گیر را ثبت کنید. نرخ کلیک روی مقصد، فرم استعلام و تماس قابل ثبت را از ابزار تحلیل سایت بخوانید.', 'سرچ کنسول'),
    ]
    for label, text, target in home_actions:
        r = add_row(home, [label, text, None], 52)
        cell = home.cell(r, 3)
        if target.startswith('https://'):
            hyperlink(cell, 'باز کردن صفحه وب', target)
        else:
            hyperlink(cell, target, f"#'{target}'!A1")
    for row in SOURCES:
        r = add_row(research, [*row[:-1], None], 62)
        hyperlink(research.cell(r, 7), 'باز کردن منبع', row[-1])
    set_filter(research)

    uses = [
        'شناسایی نیت‌های خرید، اصفهان، یکبارمصرف و دسته تترون', 'زاویه‌های دندانپزشکی، پرستاری و پارچه طرح‌دار',
        'اعتبارسنجی نیت قیمت و فروش برای دسته تترون', 'تفکیک کاور، عمده و جست‌وجوی تعریف',
        'اعتبارسنجی نیت دسته ملحفه و مقایسه عملی عرض با منبع رقیب', 'تفکیک شناخت جنس، خرید و یکبارمصرف',
        'نام متداول دسته محصول برای راهنماهای فنی', 'تفکیک تنظیف رولی و نخی از جست‌وجوی خانگی',
        'آبرفت و ساختار کجراه به عنوان زاویه محتوایی', 'اعتبارسنجی نگارش نام خانواده پارچه',
        'تفکیک تعریف محصول، خرید و استعلام قیمت', 'پارچه فرم به عنوان خوشه مکمل و نیاز محلی',
        'تطبیق کجراه سفید و کاربرد فرم', 'تعریف، فرمول و محاسبه GSM',
    ]
    signals = json.loads((ROOT / 'nasajimadar_suggest.json').read_text(encoding='utf-8'))
    for entry, use in zip(signals, uses, strict=True):
        r = add_row(suggest, [entry['seed'], '، '.join(entry['suggestions']), use, None], 68)
        hyperlink(suggest.cell(r, 4), 'پیشنهادهای گوگل', entry['url'])
    set_filter(suggest)

    for label, code, scope, ids, decision in CHECKS:
        r = add_row(overlap, [label, None, scope, ids, decision], 64)
        page_link(overlap.cell(r, 2), code)
    r = add_row(overlap, ['صفحه دوم فیلتراسیون', None, 'تعیین نقش صفحه با داده واقعی', '۲۶، ۳۵، ۶۲، ۸۹', 'این صفحه و دسته ملت‌بلون دو محصول مشترک دارند. پیش از تغییر canonical یا ادغام، کلیک، بک‌لینک و کارکرد تجاری هر صفحه را بررسی کنید.'], 59)
    page_link(overlap.cell(r, 2), 'MASK')
    counts = Counter(row[0] for row in topics)
    positions = defaultdict(list)
    for index, row in enumerate(topics, 1):
        positions[row[0]].append(index)
    for key, (label, audience, code, angle) in CLUSTERS.items():
        r = add_row(overlap, [label, None, angle, f'{counts[key]} موضوع', f'نقطه شروع این خوشه مقاله {positions[key][0]} است. برای دیدن همه موضوعات، خوشه را در شیت ۱۰۰ موضوع فیلتر کنید.'], 48)
        page_link(overlap.cell(r, 2), code)
    set_filter(overlap)

    for idx, (cluster, pair, intent, fmt, kw, secondary, title, note, slug) in enumerate(topics, 1):
        dest, extra = pair.split(',')
        if idx == 86:
            dest, extra = 'BED', 'PAT'
        audience = CLUSTERS[cluster][1]
        stage = '۱ · آغاز' if idx <= 20 else '۲ · توسعه' if idx <= 60 else '۳ · تخصصی' if idx <= 92 else '۳ · مکمل'
        topic_row = add_row(main, [idx, (idx - 1) // 4 + 1, stage, title, kw, secondary, INTENTS[intent], CLUSTERS[cluster][0], audience, None, 'پیشنهاد'], 47, (1, 2, 3, 11))
        page_link(main.cell(topic_row, 10), dest)
        format_cell(main.cell(topic_row, 3), 'D5F3EF' if idx <= 20 else 'E5F0F9' if idx <= 60 else 'EDF1F6', True, align='center')
        siblings = positions[cluster]
        pivot = siblings.index(idx)
        candidates = [siblings[0], *siblings[max(0, pivot - 1):pivot], *siblings[pivot + 1:pivot + 2]]
        related = '، '.join(str(other) for other in dict.fromkeys(candidates) if other != idx)
        r = add_row(brief, [idx, title, FORMATS[fmt], note, None, None, related, row_cta(cluster, dest), slug], 64, (1, 7))
        page_link(brief.cell(r, 5), dest)
        page_link(brief.cell(r, 6), extra)
        brief.cell(r, 9).alignment = Alignment(horizontal='left', vertical='center', wrap_text=True, readingOrder=1)
    main.freeze_panes = 'D5'
    brief.freeze_panes = 'B5'
    state = DataValidation(type='list', formula1='"پیشنهاد,در حال نگارش,در بازبینی,آماده,منتشر شده"', allow_blank=True, showErrorMessage=True)
    state.error = 'یکی از وضعیت‌های فهرست را انتخاب کنید.'
    main.add_data_validation(state)
    state.add('K5:K104')
    set_filter(main)
    set_filter(brief)

    steps = [
        ('استخراج داده', 'Performance > Search results با Search type = Web. بازه ۳ ماه اخیر و مقایسه با ۳ ماه پیشین. برای واژه‌های فصلی، بازه مشابه سال قبل را بررسی کنید.', 'تب‌های Queries و Pages را با کلیک، نمایش، CTR و میانگین موقعیت خروجی بگیرید. جفت عبارت و صفحه را با فیلتر Query و خروجی Pages بردارید.', PERF),
        ('اولویت سریع', 'عبارت‌های مرتبط با سبد اصلی، نمایش کافی و موقعیت حدود ۴ تا ۲۰ را بررسی کنید. کف نمایش را بر اساس توزیع داده سایت تنظیم کنید.', 'اگر صفحه مناسب از قبل نمایش دارد، ابتدا همان صفحه را بهتر کنید. اگر نیت آموزشی و صفحه مستقلی لازم است، مقاله مرتبط را جلو بیاورید.', PERF),
        ('بررسی هم‌پوشانی', 'عبارت مشترک را فیلتر کنید و URLهایی را که در تب Pages نمایش دارند بررسی کنید. تغییر صفحه رتبه‌گیر را در دو بازه زمانی مقایسه کنید.', 'نیت مشابه و جابه‌جایی مستمر بین URLها را برای تفکیک نقش یا ادغام بررسی کنید. از تغییر فنی بدون بررسی داده و محتوای هر صفحه پرهیز کنید.', PERF),
        ('فرصت از دست‌رفته', 'نمایش بالا و CTR پایین را در موقعیت و نوع دستگاه مشابه بررسی کنید. عبارت را با عنوان صفحه، اسنیپت و محتوای واقعی تطبیق دهید.', 'بهبود عنوان و توضیح جایگزین را برای صفحه مرتبط آزمایش کنید. تاریخ تغییر و نتایج دو بازه قابل مقایسه را ثبت کنید.', PERF),
        ('ردیابی مقاله و فروش', 'برای مقاله‌های منتشرشده نتیجه URL Inspection و عملکرد ۲۸ و ۵۶ روز بعد را ثبت کنید. معیار تعامل یا استعلام را در ابزار تحلیل سایت تعریف کنید.', 'برای اولویت بعدی، نمایش و کلیک را کنار کلیک به دسته، فرم، تماس و سرنخ واجد شرایط بخوانید.', 'https://support.google.com/webmasters/answer/9012289?hl=en'),
    ]
    for name, action, decision, url in steps:
        r = add_row(gsc, [name, action, decision, None], 66)
        hyperlink(gsc.cell(r, 4), 'راهنمای گوگل', url)
    gsc.merge_cells('A11:D11')
    gsc['A11'] = 'قالب ثبت بازنگری بر اساس خروجی گزارش عملکرد'
    format_cell(gsc['A11'], NAVY, True, WHITE, 12)
    gsc.row_dimensions[11].height = 26
    for r, cells in enumerate([
        ('تاریخ و بازه', 'عبارت و نشانی صفحه', 'نمایش، کلیک، CTR و موقعیت', 'شناسه مقاله'),
        ('مرحله اقدام', 'مشاهده از خروجی', 'تصمیم و دلیل تغییر اولویت', 'تاریخ بررسی مجدد'),
    ], 12):
        for col, value in enumerate(cells, 1):
            format_cell(gsc.cell(r, col, value), BAND, True, INK)
        gsc.row_dimensions[r].height = 29
    return workbook


def verify(path, topics):
    check = load_workbook(path)
    assert len(check.sheetnames) == 7
    main, brief = check['۱۰۰ موضوع'], check['بریف نگارش']
    assert main.max_row == brief.max_row == 104
    assert main.auto_filter.ref == 'A4:K104' and brief.auto_filter.ref == 'A4:I104'
    assert main.sheet_view.rightToLeft and len(main.data_validations.dataValidation) == 1
    assert Counter(main.cell(r, 2).value for r in range(5, 105)) == Counter({n: 4 for n in range(1, 26)})
    for idx, row in enumerate(topics, 1):
        r = idx + 4
        assert main.cell(r, 1).value == brief.cell(r, 1).value == idx
        assert main.cell(r, 4).value == brief.cell(r, 2).value == row[6].replace('؛', ' –')
        assert main.cell(r, 5).value == row[4] and brief.cell(r, 9).value == row[8]
        assert all(main.cell(r, c).value for c in range(1, 12))
        assert all(brief.cell(r, c).value for c in range(1, 10))
        known = {DOMAIN + url for _, url in PAGES.values()}
        assert main.cell(r, 10).hyperlink.target in known
        assert brief.cell(r, 5).hyperlink.target == main.cell(r, 10).hyperlink.target
        assert brief.cell(r, 6).hyperlink.target in known
    assert check['پیشنهادهای گوگل'].max_row == 18
    assert check['رقبا و منابع'].max_row == 4 + len(SOURCES)
    assert check['شروع']['C5'].hyperlink.location == "'۱۰۰ موضوع'!A1"
    assert not any(c.data_type == 'f' for sheet in check for row in sheet for c in row)
    check.close()


if __name__ == '__main__':
    records = load_topics()
    book = build_workbook(records)
    if OUT.exists():
        raise FileExistsError(OUT)
    book.save(OUT)
    verify(OUT, records)
    print(f'Validated {len(records)} topics, 25 weeks, 7 worksheets, {OUT.stat().st_size:,} bytes')
