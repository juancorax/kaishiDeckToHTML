<?php

if (version_compare(PHP_VERSION, '8.4', '<')) {
    exit('Error: PHP 8.4 or higher is required'.PHP_EOL);
}
if (! class_exists('ZipArchive')) {
    exit("Error: The 'ZipArchive' extension is required".PHP_EOL);
}
if (! shell_exec('which zstd')) {
    exit("Error: The 'zstd' CLI tool is required".PHP_EOL);
}

$apkgFile = 'Kaishi.1.5k.apkg';

if (! file_exists($apkgFile)) {
    exit("Error: '$apkgFile' not found in this directory".PHP_EOL);
}

echo "'$apkgFile' found!".PHP_EOL;

$zip = new ZipArchive;
$apkgFileOpened = $zip->open($apkgFile);

if ($apkgFileOpened !== true) {
    exit('Error: Failed to open the .apkg file'.PHP_EOL);
}

$compressedDbFile = 'collection.anki21b';

$dbExtractionSucceeded = $zip->extractTo(__DIR__, $compressedDbFile);
$zip->close();

if ($dbExtractionSucceeded !== true) {
    exit('Error: Failed to extract the database'.PHP_EOL);
}

$dbFile = 'collection.sqlite';

exec("zstd -d $compressedDbFile -o $dbFile > /dev/null 2>&1");

$dbConnection = new SQLite3($dbFile);

$outputFile = 'index.html';
$outputFilePointer = fopen($outputFile, 'w');

$dbQuery = 'SELECT flds FROM notes';
$deckNotes = $dbConnection->query($dbQuery);

$deckNotes->fetchArray(SQLITE3_ASSOC);

fwrite($outputFilePointer, <<<'_EOF_'
    <!doctype html>
    <html lang="ja">
    <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kaishi 1.5k - HTML</title>
    </head>
    <body>
    <h1>Kaishi 1.5k - HTML</h1>
    <p>
    Get the Anki deck
    <a href="https://github.com/donkuri/Kaishi/releases/latest">here</a>
    </p>
    <table border="1">
    <thead>
    <tr>
    <th>#</th>
    <th>Expression</th>
    <th>Reading</th>
    <th>Glossary</th>
    <th>Sentence</th>
    <th>Translation</th>
    <th>Note</th>
    </tr>
    </thead>
    <tbody>

    _EOF_
);

$number = 1;

while ($note = $deckNotes->fetchArray(SQLITE3_ASSOC)) {
    $fields = explode("\x1f", $note['flds']);

    $expression = trim(strip_tags($fields[0] ?? ''));
    $reading = trim(strip_tags($fields[1] ?? ''));
    $glossary = trim(strip_tags($fields[2] ?? ''));
    $sentence = trim(strip_tags($fields[5] ?? ''));
    $translation = trim(strip_tags($fields[6] ?? ''));
    $note = trim(strip_tags($fields[9] ?? ''));

    $sentence = str_replace('」B', '」<br>B', $sentence);
    $translation = str_replace('B:', '<br>B:', $translation);

    fwrite($outputFilePointer, <<<_EOF_
        <tr>
        <td>$number</td>
        <td>$expression</td>
        <td>$reading</td>
        <td>$glossary</td>
        <td>$sentence</td>
        <td>$translation</td>
        <td>$note</td>
        </tr>

        _EOF_
    );

    $number++;
}

fwrite($outputFilePointer, <<<'_EOF_'
    </tbody>
    </table>
    </body>
    </html>
    _EOF_
);

fclose($outputFilePointer);
$dbConnection->close();

unlink($compressedDbFile);
unlink($dbFile);

echo "'$outputFile' created!".PHP_EOL;
