<?php
/** Dev helper: writes measure.html that reports each page's content height. */
declare(strict_types=1);
$h = (string) file_get_contents(__DIR__ . '/guide.rendered.html');
$js = '<script>document.fonts.ready.then(function(){var out=[];document.querySelectorAll(".page").forEach(function(p,i){out.push((i+1)+":"+p.scrollHeight+"\/"+p.offsetHeight)});document.documentElement.innerHTML="<body><pre id=r>"+out.join("|")+"<\/pre><\/body>";});</script>';
$h = str_replace('</body>', $js . '</body>', $h);
file_put_contents(__DIR__ . '/measure.html', $h);
echo "measure.html written\n";
