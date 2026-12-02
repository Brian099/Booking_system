<?php
/**
 * 把 phpMyAdmin 导出的 freight_system.sql 转成系统可导入的 CSV。
 * 用法：php sql2csv.php <输入.sql> <输出.csv>
 */

if ($argc < 3) {
    fwrite(STDERR, "用法: php sql2csv.php <输入.sql> <输出.csv>\n");
    exit(1);
}

$sqlPath = $argv[1];
$csvPath = $argv[2];

$sql = file_get_contents($sqlPath);
if ($sql === false) {
    fwrite(STDERR, "无法读取 $sqlPath\n");
    exit(1);
}

// 只取 freight_logs 的 INSERT 语句
preg_match_all('/INSERT INTO `freight_logs`\s*\([^)]*\)\s*VALUES\s*(.+?);/s', $sql, $matches);
if (empty($matches[1])) {
    fwrite(STDERR, "没有找到 freight_logs 的 INSERT 语句\n");
    exit(1);
}

$rows = [];
$seen = [];
$duplicates = 0;
$invalid = 0;

foreach ($matches[1] as $block) {
    $len = strlen($block);
    $i = 0;

    while ($i < $len) {
        if ($block[$i] !== '(') {
            $i++;
            continue;
        }

        $i++; // 跳过 '('
        $values = [];
        $current = '';
        $inQuote = false;

        while ($i < $len) {
            $c = $block[$i];

            if ($inQuote) {
                if ($c === '\\') {
                    $current .= $block[$i + 1] ?? '';
                    $i += 2;
                    continue;
                }
                if ($c === "'") {
                    if (($block[$i + 1] ?? '') === "'") { // 转义的 ''
                        $current .= "'";
                        $i += 2;
                        continue;
                    }
                    $inQuote = false;
                    $i++;
                    continue;
                }
                $current .= $c;
                $i++;
                continue;
            }

            if ($c === "'") {
                $inQuote = true;
                $i++;
                continue;
            }
            if ($c === ',') {
                $values[] = $current;
                $current = '';
                $i++;
                continue;
            }
            if ($c === ')') {
                $values[] = $current;
                $i++;
                break;
            }
            if (!ctype_space($c)) {
                $current .= $c;
            }
            $i++;
        }

        if (count($values) < 5) {
            $invalid++;
            continue;
        }

        // 列顺序：id, track_no, carrier, fee, created_at
        $trackNo = trim($values[1]);
        $fee = trim($values[3]);
        $createdAt = trim($values[4]);

        if ($trackNo === '' || $trackNo === 'NULL') {
            $invalid++;
            continue;
        }
        if ($fee === '' || $fee === 'NULL' || !is_numeric($fee)) {
            $invalid++;
            continue;
        }
        if ($createdAt === '' || $createdAt === 'NULL' || strtotime($createdAt) === false) {
            $createdAt = date('Y-m-d H:i:s');
        }

        if (isset($seen[$trackNo])) {
            $duplicates++;
            continue;
        }
        $seen[$trackNo] = true;

        $rows[] = [$trackNo, $fee, $createdAt];
    }
}

$handle = fopen($csvPath, 'w');
if ($handle === false) {
    fwrite(STDERR, "无法写入 $csvPath\n");
    exit(1);
}

// Excel 打开中文不乱码
fwrite($handle, "\xEF\xBB\xBF");
fputcsv($handle, ['运单号', '运费', '录入时间']);
foreach ($rows as $row) {
    fputcsv($handle, $row);
}
fclose($handle);

echo "解析语句: " . count($matches[1]) . " 段\n";
echo "写入记录: " . count($rows) . " 条\n";
echo "重复跳过: {$duplicates} 条\n";
echo "无效跳过: {$invalid} 条\n";
echo "输出文件: {$csvPath}\n";
