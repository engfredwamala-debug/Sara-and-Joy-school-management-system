import os, sys

files = [
    r'c:\xampp\htdocs\school_management_system\budget.php',
    r'c:\xampp\htdocs\school_management_system\term_reset.php',
    r'c:\xampp\htdocs\school_management_system\student_export.php',
    r'c:\xampp\htdocs\school_management_system\student_discounts.php',
    r'c:\xampp\htdocs\school_management_system\students_director.php',
    r'c:\xampp\htdocs\school_management_system\finances_director.php',
    r'c:\xampp\htdocs\school_management_system\academic_director.php',
    r'c:\xampp\htdocs\school_management_system\dashboard_director.php',
    r'c:\xampp\htdocs\school_management_system\fees.php',
    r'c:\xampp\htdocs\school_management_system\payments.php',
    r'c:\xampp\htdocs\school_management_system\branches.php',
    r'c:\xampp\htdocs\school_management_system\branch_detail.php',
    r'c:\xampp\htdocs\school_management_system\users.php',
    r'c:\xampp\htdocs\school_management_system\profile.php',
    r'c:\xampp\htdocs\school_management_system\data_transfer.php',
    r'c:\xampp\htdocs\school_management_system\enrollment_reset.php',
    r'c:\xampp\htdocs\school_management_system\export_archive.php',
    r'c:\xampp\htdocs\school_management_system\old_data_panel.php',
    r'c:\xampp\htdocs\school_management_system\academic_records.php',
    r'c:\xampp\htdocs\school_management_system\teachers.php',
    r'c:\xampp\htdocs\school_management_system\dashboard.php',
]

# Each pair: (mojibake_bytes, clean_ascii_bytes)
# The mojibake bytes are the literal UTF-8 encoding of the special char,
# which appears as garbled text because the file is being interpreted as Latin-1.
pairs = [
    (b'\xe2\x80\x94', b'--'),    # U+2014 em dash
    (b'\xe2\x80\x93', b'-'),     # U+2013 en dash
    (b'\xe2\x80\x9c', b'"'),     # U+201C left double quote
    (b'\xe2\x80\x99', b"'"),     # U+2019 right single quote / apostrophe
    (b'\xe2\x80\x98', b"'"),     # U+2018 left single quote
    (b'\xe2\x80\x9d', b'"'),     # U+201D right double quote
    (b'\xe2\x94\x80', b'-'),     # U+2500 box drawing horizontal
    (b'\xe2\x88\x92', b'-'),     # U+2212 minus sign
    (b'\xe2\x80\xa6', b'...'),   # U+2026 ellipsis
    (b'\xe2\x80\xa2', b'*'),     # U+2022 bullet
    (b'\xc2\xa0',     b' '),     # U+00A0 non-breaking space
]

total_fixed = 0
total_replacements = 0

for fpath in files:
    if not os.path.exists(fpath):
        print(f'SKIP (not found): {fpath}')
        continue

    with open(fpath, 'rb') as f:
        content = f.read()

    original = content
    file_count = 0

    for moji, clean in pairs:
        n = content.count(moji)
        if n:
            content = content.replace(moji, clean)
            file_count += n

    if content != original:
        with open(fpath, 'wb') as f:
            f.write(content)
        print(f'FIXED  [{file_count:4d} replacements]  {fpath}')
        total_fixed += 1
        total_replacements += file_count
    else:
        print(f'CLEAN  (no mojibake)            {fpath}')

print()
print(f'Done. {total_fixed} file(s) fixed, {total_replacements} total replacements.')
