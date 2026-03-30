<?php
require 'includes/env.php';

use Symfony\Component\Process\Process;

header("Content-Type: application/json");

const POSSIBLE_FORMATS = ['mp3', 'mp4'];

$publicDir = __DIR__;
$downloadFolder = trim(env('DOWNLOAD_FOLDER', 'download/'), "/\\");
$downloadDir = $publicDir . DIRECTORY_SEPARATOR . $downloadFolder . DIRECTORY_SEPARATOR;
$cookiePath = realpath($publicDir . DIRECTORY_SEPARATOR . env('COOKIE_FILE', '../cookies.txt'));
$ytDlpPath = trim((string)env('YTDLP_PATH', 'C:\\yt-dlp\\yt-dlp.exe'));
$ytDlpBinDir = dirname($ytDlpPath);
$ytDlpConfigPath = trim((string)env('YTDLP_CONFIG_PATH', $ytDlpBinDir . '\\yt-dlp.conf'));
$nodeBinDir = trim((string)env('NODE_BIN_DIR', 'C:\\Program Files\\nodejs'));
$ffmpegBinDir = trim((string)env('FFMPEG_BIN_DIR', ''));
$publicBaseUrl = rtrim((string)env('PUBLIC_URL', ''), "/\\");
$mp3AudioQuality = trim((string)env('MP3_AUDIO_QUALITY', '320K'));
$mp3AudioSampleRate = trim((string)env('MP3_AUDIO_SAMPLE_RATE', '48000'));

if (!is_dir($downloadDir))
    mkdir($downloadDir, 0777, true);

function YTBaseCommand(string $ytDlpPath, string $ytDlpConfigPath, $cookiePath, string $ffmpegBinDir): array
{
    $command = [
        $ytDlpPath,
        '--config-locations', $ytDlpConfigPath,
        '--js-runtimes', 'node',
        '--remote-components', 'ejs:github',
        '--no-playlist'
    ];

    if ($ffmpegBinDir !== '')
    {
        $command[] = '--ffmpeg-location';
        $command[] = $ffmpegBinDir;
    }

    if ($cookiePath && file_exists($cookiePath))
    {
        $command[] = '--cookies';
        $command[] = $cookiePath;
    }

    $proxy = env('PROXY');
    if ($proxy !== null && strlen(trim($proxy)) > 0)
    {
        $command[] = '--proxy';
        $command[] = trim($proxy);
    }

    return $command;
}

function YTRunCommand(array $command): string
{
    $env = $_ENV;
    global $ytDlpBinDir, $nodeBinDir, $ffmpegBinDir;

    $pathEntries = [];
    foreach ([$ytDlpBinDir, $nodeBinDir, $ffmpegBinDir, getenv('PATH')] as $entry)
    {
        $entry = trim((string)$entry);
        if ($entry !== '')
            $pathEntries[] = $entry;
    }

    $env['PATH'] = implode(';', $pathEntries);

    $process = new Process($command, null, $env);
    $process->setTimeout(600);
    $process->run();

    if (!$process->isSuccessful())
    {
        $error = trim($process->getErrorOutput());
        if ($error === '')
            $error = trim($process->getOutput());

        throw new Exception($error !== '' ? $error : 'Falha ao executar yt-dlp.');
    }

    return $process->getOutput();
}

function ProbeDuration(string $filePath): int
{
    $ffprobe = trim((string)shell_exec('where.exe ffprobe 2>NUL'));
    if ($ffprobe === '')
        return 0;

    $process = new Process([
        $ffprobe,
        '-v', 'error',
        '-show_entries', 'format=duration',
        '-of', 'default=noprint_wrappers=1:nokey=1',
        $filePath
    ]);
    $process->setTimeout(60);
    $process->run();

    if (!$process->isSuccessful())
        return 0;

    return (int)round((float)trim($process->getOutput()));
}

function LoadInfoJson(string $downloadDir, string $baseName, string $fallbackId = ''): array
{
    $candidates = array_merge(
        glob($downloadDir . $baseName . '.info.json') ?: [],
        glob($downloadDir . $baseName . '.*.info.json') ?: []
    );

    if ($fallbackId !== '' && $fallbackId !== $baseName)
    {
        $candidates = array_merge(
            $candidates,
            glob($downloadDir . $fallbackId . '.info.json') ?: [],
            glob($downloadDir . $fallbackId . '.*.info.json') ?: []
        );
    }

    foreach ($candidates as $candidate)
    {
        $decoded = json_decode((string)file_get_contents($candidate), true);
        if (is_array($decoded))
            return $decoded;
    }

    return [];
}

if(isset($_GET["youtubelink"]) && !empty($_GET["youtubelink"]))
{
    $youtubelink = $_GET["youtubelink"];
    $startAt = $_GET["startAt"] ?? null;
    $endAt = $_GET["endAt"] ?? null;
    $format = $_GET['format'] ?? 'mp3';

    if(!in_array($format, POSSIBLE_FORMATS))
    {
        http_response_code(400);
        die(json_encode(array("error" => true, "message" => "Invalid format: only mp3 or mp4 are possible")));
    }

    $success = preg_match('#(?<=v=)[a-zA-Z0-9-]+(?=&)|(?<=v\/)[^&\n]+|(?<=v=)[^&\n]+|(?<=youtu.be/)[^&\n]+#', $youtubelink, $matches);

    if(!$success)
    {
        http_response_code(400);
        die(json_encode(array("error" => true, "message" => "No video specified")));
    }

    $id = $matches[0];

    if (!empty($startAt) || !empty($endAt))
    {
        if (!empty($startAt) && !empty($endAt) && (int)$startAt >= (int)$endAt)
        {
            http_response_code(400);
            die(json_encode(array("error" => true, "message" => "Invalid time range: startAt must be less than endAt")));
        }

        $query = parse_url($youtubelink, PHP_URL_QUERY);
        parse_str($query, $params);

        if (!empty($startAt))
            $params['start'] = $startAt;

        if (!empty($endAt))
            $params['end'] = $endAt;

        $youtubelink = strtok($youtubelink, '?') . '?' . http_build_query($params);
    }

    try
    {
        $cacheSuffix = '';
        if (!empty($startAt))
            $cacheSuffix .= '_s' . max(0, (int)$startAt);
        if (!empty($endAt))
            $cacheSuffix .= '_e' . max(0, (int)$endAt);

        $cacheBaseName = $id . $cacheSuffix;
        $finalFilePath = $downloadDir . $cacheBaseName . '.' . $format;
        if (!file_exists($finalFilePath))
        {
            $downloadCommand = YTBaseCommand($ytDlpPath, $ytDlpConfigPath, $cookiePath, $ffmpegBinDir);
            $downloadCommand[] = '--newline';
            $downloadCommand[] = '--write-info-json';
            $downloadCommand[] = '--output';
            $downloadCommand[] = $downloadDir . $cacheBaseName . '.%(ext)s';

            if (!empty($startAt) || !empty($endAt))
            {
                $downloadCommand[] = '--download-sections';
                $downloadCommand[] = '*from-url';
            }

            if($format === 'mp3')
            {
                $downloadCommand[] = '--extract-audio';
                $downloadCommand[] = '--audio-format';
                $downloadCommand[] = 'mp3';
                $downloadCommand[] = '--audio-quality';
                $downloadCommand[] = $mp3AudioQuality;
                $downloadCommand[] = '--postprocessor-args';
                $downloadCommand[] = '-ar ' . $mp3AudioSampleRate . ' -ac 2';
            }
            else
            {
                $downloadCommand[] = '--format';
                $downloadCommand[] = 'bestvideo[ext=mp4]+bestaudio[ext=m4a]/best[ext=mp4]/best';
            }

            $downloadCommand[] = $youtubelink;
            YTRunCommand($downloadCommand);
        }

        if (!file_exists($finalFilePath))
            throw new Exception('O arquivo final nao foi gerado pelo yt-dlp.');

        $metadata = LoadInfoJson($downloadDir, $cacheBaseName, $id);
        $duration = isset($metadata['duration']) ? (int)$metadata['duration'] : ProbeDuration($finalFilePath);

        if(env('DOWNLOAD_MAX_LENGTH', 0) > 0 && $duration > env('DOWNLOAD_MAX_LENGTH', 0))
            throw new Exception("The duration of the video is {$duration} seconds while max video length is ".env('DOWNLOAD_MAX_LENGTH')." seconds.");

        if ($publicBaseUrl !== '')
            $url = $publicBaseUrl . '/';
        else
        {
            $dirname = dirname($_SERVER['PHP_SELF']);
            $url = $_SERVER['REQUEST_SCHEME'] . '://' . $_SERVER['HTTP_HOST'] .
                ($dirname == '/' ? '' : $dirname) . "/";
        }

        $json = json_encode(array(
            "error" => false,
            "youtube_id" => $metadata['id'] ?? $id,
            "title" => $metadata['title'] ?? pathinfo($finalFilePath, PATHINFO_FILENAME),
            "alt_title" => $metadata['alt_title'] ?? '',
            "duration" => $duration,
            "file" => $url . $downloadFolder . '/' . basename($finalFilePath),
            "uploaded_at" => $metadata['upload_date'] ?? null
        ));

        if(env('ENABLE_LOG', false))
        {
            $now = new DateTime();
            $file = fopen('logs/'.$now->format('Ymd').'.log', 'a');
            fwrite($file, '[' . $now->format('H:i:s') . '] ' . $json . PHP_EOL);
            fclose($file);
        }

        echo $json;
    }
    catch (Exception $e)
    {
        http_response_code(400);
        echo json_encode(array("error" => true, "message" => $e->getMessage()));
    }
}
else if(isset($_GET["delete"]) && !empty($_GET["delete"]))
{
    $id = $_GET["delete"];
    $format = $_GET["format"] ?? POSSIBLE_FORMATS;

    if(empty($format))
        $format = POSSIBLE_FORMATS;

    if(!is_array($format))
        $format = [$format];

    $removedFiles = [];

    foreach($format as $f) {
        $localFile = $downloadDir . $id . "." . $f;
        if(file_exists($localFile)) {
            unlink($localFile);
            $removedFiles[] = $f;
        }
    }
    
    $resultNotRemoved = array_diff(POSSIBLE_FORMATS, $removedFiles);

    if(empty($removedFiles))
        $message = 'No files removed.';
    else
        $message = 'Removed files: ' . implode(', ', $removedFiles) . '.';

    if(!empty($resultNotRemoved))
        $message .= ' Not removed: ' . implode(', ', $resultNotRemoved);

    echo json_encode(array(
        "error" => false,
        "message" => $message
    ));
}
else
{
    http_response_code(400);
    echo json_encode(array("error" => true, "message" => "Invalid request: missing 'youtubelink' parameter"));
}
?>
