import getpass
import json
from pathlib import Path
import shutil
import subprocess
import sys
import warnings


def main():
    php = shutil.which('php')
    if not php or not sys.stdin.isatty():
        sys.exit('Нужны локальный PHP 8.1+ и интерактивный терминал.')
    warnings.simplefilter('error', getpass.GetPassWarning)
    print('Логин: 3–50 латинских букв, цифр или _. Пароль: 8–72 байта UTF-8.', file=sys.stderr)
    print('Логин администратора: ', end='', file=sys.stderr, flush=True)
    login = input().strip()
    print('Email администратора: ', end='', file=sys.stderr, flush=True)
    email = input().strip()
    password = getpass.getpass('Пароль: ')
    if password != getpass.getpass('Повторите пароль: '):
        sys.exit('Пароли не совпадают.')
    result = subprocess.run(
        [php, str(Path(__file__).with_name('admin-sql.php'))],
        input=json.dumps(dict(login=login, email=email, password=password)),
        text=True, capture_output=True,
    )
    if result.returncode:
        sys.exit('SQL не создан. Проверьте формат логина/email и длину пароля.')
    sys.stdout.write(result.stdout)


if __name__ == '__main__':
    try:
        main()
    except (getpass.GetPassWarning, KeyboardInterrupt, EOFError):
        sys.exit('Создание отменено; пароль не сохранен.')
