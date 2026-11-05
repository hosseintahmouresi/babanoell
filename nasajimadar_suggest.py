import json
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from urllib.parse import urlencode
from urllib.request import Request, urlopen

SEEDS = ['پارچه بیمارستانی', 'پارچه اسکراب', 'پارچه تترون بیمارستانی', 'پارچه اسپان باند', 'پارچه ملحفه بیمارستانی', 'پارچه لباس بیمار', 'پارچه گان جراحی', 'پارچه تنظیف', 'پارچه ترگال', 'پارچه اسپان لیس', 'پارچه ملت بلون', 'پارچه فرم مدارس', 'پارچه کجراه', 'گرماژ پارچه']

def suggest(seed):
    url = 'https://www.google.com/complete/search?' + urlencode({'client': 'firefox', 'hl': 'fa', 'q': seed})
    try:
        with urlopen(Request(url, headers={'User-Agent': 'Mozilla/5.0'}), timeout=10) as response:
            data = json.loads(response.read())
        return {'seed': seed, 'url': url, 'suggestions': data[1]}
    except Exception as error:
        return {'seed': seed, 'url': url, 'error': str(error)}

with ThreadPoolExecutor(max_workers=4) as pool:
    output = list(pool.map(suggest, SEEDS))
Path('nasajimadar_suggest.json').write_text(json.dumps(output, ensure_ascii=False, indent=2), encoding='utf-8')
print(f'{sum("suggestions" in item for item in output)} of {len(output)} successful')
