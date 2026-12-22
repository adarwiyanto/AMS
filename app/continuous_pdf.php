<?php
/** Single-page PDF renderer tanpa Composer. Ukuran halaman menyesuaikan tinggi konten. */
class AMSContinuousPDF {
  private array $operations = [];
  private array $images = [];
  private float $y = 30;
  private float $width = 595.28;
  private float $margin = 42;
  private float $fontSize = 11;
  private ?float $fixedHeight = null;
  private array $pageOperations = [];
  private bool $strictPage=false;
  private ?float $contentBottom=null;
  public function __construct(string $format = 'continuous', bool $strictPage=false) {
    $this->strictPage=$strictPage;
    if ($format === 'a5') { $this->width=419.53; $this->fixedHeight=595.28; $this->margin=25; }
    elseif ($format === 'a4') $this->fixedHeight=841.89;
  }
  private function space(float $height): void {
    if ($this->fixedHeight !== null && $this->y+$height>($this->contentBottom??($this->fixedHeight-$this->margin)) && $this->operations) {
      if($this->strictPage)throw new RuntimeException('Isi surat terlalu panjang untuk satu halaman. Ringkas isi tanpa menghilangkan informasi penting.');
      $this->pageOperations[]=$this->operations; $this->operations=[]; $this->y=30;
    }
  }
  public function reserve(float $height): void { $this->space($height); }
  public function pageWidth(): float {return $this->width;}
  public function left(): float {return $this->margin;}
  public function cursor(): float {return $this->y;}
  public function gap(float $height): void {$this->space($height);$this->y+=$height;}
  public function protectFooter(float $height): void {
    if($this->strictPage && $this->fixedHeight!==null)$this->contentBottom=$this->fixedHeight-$this->margin-$height;
  }
  public function footerStart(float $height): void {
    $this->contentBottom=null;
    $this->space($height);
    $this->strictPage=true;
    if($this->fixedHeight!==null)$this->y=max($this->y,$this->fixedHeight-$this->margin-$height);
  }
  public function block(string $value,int $size=11,bool $bold=false,string $align='left',float $gap=3,?float $x=null,?float $width=null): void {
    $x=$x??$this->margin;$width=$width??($this->width-2*$this->margin);
    foreach(preg_split('/\R/u',$value)?:[''] as $paragraph)foreach($this->wrap($paragraph,$size,$width) as $line){
      $this->space($size*1.32);
      $offset=$align==='center'?max(0,($width-$this->estimate($line,$size))/2):0;
      $this->operations[]=['text',$x+$offset,$this->y,$size,$bold?'F2':'F1',$this->txt($line)];
      $this->y+=$size*1.32;
    }
    $this->y+=$gap;
  }
  public function row(array $cells,int $size=10): void {
    $width=($this->width-2*$this->margin)/count($cells);
    $lines=[];
    foreach($cells as $cell){
      $col=[];
      foreach(preg_split('/\R/u',(string)$cell)?:[''] as $p)foreach($this->wrap($p,$size,$width-9) as $line)$col[]=$line;
      $lines[]=$col;
    }
    $height=max(array_map('count',$lines))*$size*1.32+5;
    $this->space($height);
    // Very long text uses flowing blocks instead of drawing past a page boundary.
    if($this->fixedHeight!==null&&$height>$this->fixedHeight-30-$this->margin){
      foreach($cells as $value)$this->block((string)$value,$size);return;
    }
    foreach($lines as $i=>$col)foreach($col as $j=>$line)
      $this->operations[]=['text',$this->margin+$i*$width,$this->y+$j*$size*1.32,$size,$i%2===0?'F2':'F1',$this->txt($line)];
    $this->y+=$height;
  }
  public function identity(string $label,string $value,int $size=10): void {
    $labelWidth=$this->width<500?88:125;
    $left=$this->margin;$right=$left+$labelWidth;
    $lines=[];foreach(preg_split('/\R/u',$value)?:[''] as $p)foreach($this->wrap($p,$size,$this->width-$this->margin-$right-10) as $l)$lines[]=$l;
    $height=count($lines)*$size*1.28+3;
    if($this->fixedHeight!==null&&$height>$this->fixedHeight-30-$this->margin){$this->block($label,$size,true);$this->block($value,$size);return;}
    $this->space($height);
    $this->operations[]=['text',$left,$this->y,$size,'F2',$this->txt($label)];
    foreach($lines as $j=>$line)$this->operations[]=['text',$right,$this->y+$size*1.28*$j,$size,'F1',$this->txt(($j===0?': ':'  ').$line)];
    $this->y+=$height;
  }
  public function letterhead(?string $logo,string $clinic,string $address,string $sip): void {
    $top=$this->y;$x=$this->margin;$end=$top;
    if($logo){$this->image($logo,46,46,true);$end=$this->y;$this->y=$top;$x+=58;}
    $w=$this->width-$this->margin-$x;
    $this->block($clinic,15,true,'left',2,$x,$w);
    if($address!=='')$this->block($address,9,false,'left',2,$x,$w);
    if($sip!=='')$this->block('SIP: '.$sip,9,false,'left',2,$x,$w);
    $this->y=max($this->y,$end)+3;
  }
  public function finishFooter(float $bottom): void {
    if($this->fixedHeight!==null&&max($this->y,$bottom)>$this->fixedHeight-$this->margin)
      throw new RuntimeException('Informasi penerbit terlalu panjang untuk area QR.');
    $this->y=max($this->y,$bottom);
  }
  public function qrAt(array $matrix,float $size,float $x,float $y): void {$this->operations[]=['qr',$matrix,$x,$y,$size];}
  public function blueRule(): void {$this->space(12);$this->operations[]=['blueLine',$this->margin,$this->y,$this->width-$this->margin];$this->y+=12;}

  public function qr(array $matrix, float $size=105): void {
    $this->space($size+8);
    $this->operations[]=['qr',$matrix,$this->width-$this->margin-$size,$this->y,$size];
    $this->y+=$size+8;
  }
  private function txt(string $str): string {
    $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $str);
    $converted = $converted === false ? $str : $converted;
    return str_replace(["\\",'(',')',"\r","\n"], ['\\\\','\\(','\\)',' ',' '], $converted);
  }
  private function estimate(string $str, float $size): float {
    $encoded=(string)@iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$str);
    $total=0.0;
    foreach(str_split($encoded) as $c) {
      if(str_contains('MW@%',$c))$total+=.96;
      elseif(str_contains("ilIjtfr.,:;!| '",$c))$total+=.36;
      elseif(ctype_upper($c))$total+=.76;
      elseif(ord($c)>127)$total+=.75;
      else $total+=.60;
    }
    return $total*$size;
  }
  private function wrap(string $line, float $size, float $max): array {
    $words = preg_split('/\s+/u', trim($line)) ?: [];
    $lines=[]; $current='';
    foreach($words as $word) {
      if($word==='') continue;
      $test= $current===''?$word:$current.' '.$word;
      if($this->estimate($test,$size)<=$max) { $current=$test;continue; }
      if($current!=='') {$lines[]=$current;$current='';}
      while(count(preg_split('//u',$word,-1,PREG_SPLIT_NO_EMPTY))>1 && $this->estimate($word,$size)>$max) {
        $piece='';
        foreach(preg_split('//u',$word,-1,PREG_SPLIT_NO_EMPTY) as $char) {
          if($piece!=='' && $this->estimate($piece.$char,$size)>$max) break;
          $piece.=$char;
        }
        if($piece==='') break;
        $lines[]=$piece; $word=implode('',array_slice(preg_split('//u',$word,-1,PREG_SPLIT_NO_EMPTY),count(preg_split('//u',$piece,-1,PREG_SPLIT_NO_EMPTY))));
      }
      $current=$word;
    }
    if($current!=='') $lines[]=$current;
    return $lines ?: [''];
  }
  public function text(string $value, int $size=11, bool $bold=false, float $gap=3): void {
    $font=$bold?'F2':'F1';
    foreach (preg_split('/\R/u',$value) ?: [] as $paragraph) {
      foreach($this->wrap($paragraph,(float)$size,$this->width-2*$this->margin) as $line) {
        // Koordinat PDF dari bawah, dihitung setelah tinggi halaman final.
        $this->space($size*1.42);
        $this->operations[]=['text',$this->margin,$this->y,$size,$font,$this->txt($line)];
        $this->y += $size*1.42;
      }
    }
    $this->y += $gap;
  }
  public function heading(string $value): void { $this->space(42);$this->y+=9;$this->text($value,11,true,3); }
  public function rule(): void { $this->space(12);$this->operations[]=['line',$this->margin,$this->y,$this->width-$this->margin];$this->y+=12; }
  public function image(string $path, float $maxWidth=400, float $maxHeight=230,bool $strict=false): void {
    if(!is_file($path)){if($strict)throw new RuntimeException('Lampiran tidak tersedia.');return;}
    $info=@getimagesize($path);if(!$info){if($strict)throw new RuntimeException('Lampiran rusak.');return;}
    $temp=null;
    if($info[2]!==IMAGETYPE_JPEG) {
      if(!function_exists('imagecreatefromstring')){if($strict)throw new RuntimeException('PHP GD diperlukan.');return;}
      $source=@imagecreatefromstring((string)file_get_contents($path));if(!$source){if($strict)throw new RuntimeException('Gambar gagal dibaca.');return;}
      $temp=imagecreatetruecolor(imagesx($source),imagesy($source));
      imagefill($temp,0,0,imagecolorallocate($temp,255,255,255));imagecopy($temp,$source,0,0,0,0,imagesx($source),imagesy($source));
      imagedestroy($source);ob_start();imagejpeg($temp,null,82);$data=ob_get_clean();imagedestroy($temp);
    } else $data=@file_get_contents($path);
    if(!$data){if($strict)throw new RuntimeException('Gambar gagal diproses.');return;}
    $factor=min($maxWidth/$info[0],($this->width-2*$this->margin)/$info[0],$maxHeight/$info[1],1);
    $w=$info[0]*$factor;$h=$info[1]*$factor;
    $key='Im'.(count($this->images)+1);
    $this->images[$key]=['data'=>$data,'width'=>$info[0],'height'=>$info[1],'color'=>($info[2]===IMAGETYPE_JPEG&&($info['channels']??3)===1?'DeviceGray':'DeviceRGB')];
    $this->space($h+10);$this->operations[]=['image',$key,$this->margin,$this->y,$w,$h];$this->y+=$h+10;
  }
  private function renderOperations(array $operations,float $height): string {
    $stream='';
    foreach($operations as $op) {
      if($op[0]==='text') {
        [,$x,$y,$size,$font,$str]=$op;
        $stream.=sprintf("0 g BT /%s %d Tf 1 0 0 1 %.2f %.2f Tm (%s) Tj ET\n",$font,$size,$x,$height-$y-$size,$str);
      } elseif($op[0]==='blueLine') {
        $stream.=sprintf("0.02 0.30 0.62 RG 1.6 w %.2f %.2f m %.2f %.2f l S\n",$op[1],$height-$op[2],$op[3],$height-$op[2]);
      } elseif($op[0]==='line') {
        $stream.=sprintf("0.75 G 0.7 w %.2f %.2f m %.2f %.2f l S\n",$op[1],$height-$op[2],$op[3],$height-$op[2]);
      } elseif($op[0]==='qr') {
        [,$matrix,$x,$y,$size]=$op;$unit=$size/(count($matrix)+8);
        $stream.=sprintf("q 1 g %.4f %.4f %.4f %.4f re f 0 g\n",$x,$height-$y-$size,$size,$size);
        foreach($matrix as $row=>$line)foreach($line as $col=>$dark)if($dark)
          $stream.=sprintf("%.4f %.4f %.4f %.4f re\n",$x+($col+4)*$unit,$height-$y-($row+5)*$unit,$unit,$unit);
        $stream.="f Q\n";
      } else {
        [,$key,$x,$y,$w,$h]=$op;
        $stream.=sprintf("q %.2f 0 0 %.2f %.2f %.2f cm /%s Do Q\n",$w,$h,$x,$height-$y-$h,$key);
      }
    }
    return $stream;
  }
  public function bytes(): string {
    $height=$this->fixedHeight??max(841.89,$this->y+42);
    if($height>14000) throw new RuntimeException('Dokumen melebihi batas tinggi PDF.');
    $objects=[];
    $add=function(string $value) use (&$objects):int { $objects[]=$value;return count($objects); };
    $catalog=$add('');$pages=$add('');
    $regular=$add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
    $bold=$add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
    $refs=[];
    foreach($this->images as $key=>$im) {
      $refs[]='/'.$key.' '.$add('<< /Type /XObject /Subtype /Image /Width '.$im['width'].' /Height '.$im['height'].' /ColorSpace /'.$im['color'].' /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($im['data'])." >>\nstream\n".$im['data']."\nendstream").' 0 R';
    }
    $children=[];
    foreach(array_merge($this->pageOperations,[$this->operations]) as $operations){
      $stream=$this->renderOperations($operations,$height);
      $content=$add('<< /Length '.strlen($stream)." >>\nstream\n".$stream."endstream");
      $children[]=$add(sprintf('<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 %d 0 R /F2 %d 0 R >> /XObject << %s >> >> /Contents %d 0 R >>',$pages,$this->width,$height,$regular,$bold,implode(' ',$refs),$content)).' 0 R';
    }
    $objects[$catalog-1]='<< /Type /Catalog /Pages '.$pages.' 0 R >>';
    $objects[$pages-1]='<< /Type /Pages /Kids ['.implode(' ',$children).'] /Count '.count($children).' >>';
    $bytes="%PDF-1.4\n";$offset=[0];
    foreach($objects as $i=>$obj){$offset[]=strlen($bytes);$bytes.=($i+1)." 0 obj\n".$obj."\nendobj\n";}
    $xref=strlen($bytes);$bytes.="xref\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";
    for($i=1;$i<count($offset);$i++)$bytes.=sprintf('%010d 00000 n ', $offset[$i])."\n";
    return $bytes."trailer\n<< /Size ".(count($objects)+1).' /Root '.$catalog." 0 R >>\nstartxref\n".$xref."\n%%EOF";
  }
  public function output(string $filename): void {
    $bytes=$this->bytes();
    header('Content-Type: application/pdf'); header('Cache-Control: private, no-store');
    header('Content-Disposition: inline; filename="'.preg_replace('/[^a-zA-Z0-9_-]/','_',pathinfo($filename,PATHINFO_FILENAME)).'.pdf"');
    header('Content-Length: '.strlen($bytes));echo $bytes;
  }
}
