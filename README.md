# Youtube API for MV_Youtube

API em PHP para:

- buscar videos do YouTube por nome
- converter link para `mp3` ou `mp4`
- servir o arquivo final por URL publica
- atender integracoes com `MV_Youtube` em servidores SA-MP/open.mp

Este projeto foi ajustado para funcionar em `Windows + XAMPP`, com suporte a:

- `yt-dlp`
- `Node.js` para resolver os desafios JS do YouTube
- `ffmpeg` / `ffprobe`
- `cookies.txt`
- cache por `startAt` / `endAt`, usado para sincronizacao de audio

## Endpoints

- `GET /public/search.php?q=gusttavo+lima`
- `GET /public/convert.php?youtubelink=https://www.youtube.com/watch?v=VIDEO_ID`
- `GET /public/convert.php?youtubelink=https://www.youtube.com/watch?v=VIDEO_ID&startAt=35`
- `GET /public/convert.php?delete=VIDEO_ID&format=mp3`

## Requisitos

- PHP 8+
- Composer
- XAMPP, Apache ou outro webserver com PHP
- `yt-dlp`
- `Node.js`
- `ffmpeg` e `ffprobe`
- Google API Key com `YouTube Data API v3`
- `cookies.txt` em formato Netscape/Mozilla

## Estrutura esperada

Exemplo no Windows com XAMPP:

```text
C:\xampp\htdocs\youtube-api\
├─ .env
├─ .env.example
├─ cookies.txt
├─ composer.json
├─ public\
│  ├─ search.php
│  ├─ convert.php
│  ├─ download\
│  └─ logs\
```

## Instalacao no Windows + XAMPP

### 1. Copie o projeto para o XAMPP

Exemplo:

```text
C:\xampp\htdocs\youtube-api
```

### 2. Instale as dependencias do PHP

No terminal, dentro da pasta do projeto:

```bash
composer install
```

### 3. Instale o yt-dlp

Crie uma pasta para o binario:

```text
C:\yt-dlp\
```

Baixe o executavel oficial e salve como:

```text
C:\yt-dlp\yt-dlp.exe
```

Link oficial:

- <https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp.exe>

### 4. Crie o arquivo de configuracao do yt-dlp

Arquivo:

```text
C:\yt-dlp\yt-dlp.conf
```

Conteudo:

```text
--js-runtimes node
--remote-components ejs:github
```

Isso permite ao `yt-dlp` usar o `Node.js` para resolver o JavaScript atual do YouTube.

### 5. Instale o Node.js

Baixe e instale:

- <https://nodejs.org/en/download>

Teste:

```bash
node -v
npm -v
```

### 6. Instale o ffmpeg

Instale o `ffmpeg` com `ffprobe`.

Teste:

```bash
ffmpeg -version
ffprobe -version
```

Se estiver em um caminho customizado, configure o diretório em `FFMPEG_BIN_DIR` no `.env`.

### 7. Gere o cookies.txt

Exporte os cookies da sua conta logada no YouTube em formato Netscape/Mozilla e salve em:

```text
cookies.txt
```

na raiz do projeto.

Ficando assim:

```text
C:\xampp\htdocs\youtube-api\cookies.txt
```

Isso ajuda a evitar bloqueios do YouTube em VPS/datacenter.

### 8. Crie o arquivo .env

Copie `.env.example` para `.env` e ajuste os valores.

Exemplo:

```env
DOWNLOAD_FOLDER="download/"
DOWNLOAD_MAX_LENGTH=0
ENABLE_LOG=0
PROXY=
COOKIE_FILE="../cookies.txt"

YTDLP_PATH="C:\yt-dlp\yt-dlp.exe"
YTDLP_CONFIG_PATH="C:\yt-dlp\yt-dlp.conf"
NODE_BIN_DIR="C:\Program Files\nodejs"
FFMPEG_BIN_DIR="C:\Users\Administrator\AppData\Local\Programs\FFmpeg\bin"

PUBLIC_URL="http://143.20.0.136/youtube-api/public"

MP3_AUDIO_QUALITY="320K"
MP3_AUDIO_SAMPLE_RATE="48000"

API_KEY="SUA_GOOGLE_API_KEY"
MAX_RESULTS=5
HOST_PORT=80
```

### 9. Ligue ou reinicie o Apache

Depois de alterar `.env`, reinicie o Apache no XAMPP.

## Configuracoes importantes

### PUBLIC_URL

Muito importante para uso com jogo.

Se a API responder o campo `file` com `localhost`, o servidor SA-MP/open.mp pode ate receber a resposta, mas os jogadores nao vao conseguir baixar o audio.

Entao, para producao, use:

```env
PUBLIC_URL="http://IP-OU-DOMINIO/youtube-api/public"
```

Exemplo:

```env
PUBLIC_URL="http://143.20.0.136/youtube-api/public"
```

### Google API Key

A busca por nome depende da `YouTube Data API v3`.

No Google Cloud:

1. crie um projeto
2. ative `YouTube Data API v3`
3. crie uma API Key
4. coloque a key em `API_KEY` no `.env`

## Como testar

### Buscar por nome

Abra no navegador:

```text
http://localhost/youtube-api/public/search.php?q=gusttavo+lima
```

Resposta esperada:

```json
{
  "error": false,
  "message": null,
  "results": [
    {
      "id": "VIDEO_ID",
      "channel": "Canal",
      "title": "Titulo",
      "full_link": "https://youtube.com/watch?v=VIDEO_ID"
    }
  ]
}
```

### Converter por link

Abra:

```text
http://localhost/youtube-api/public/convert.php?youtubelink=https://www.youtube.com/watch?v=T67WZx7CxY8
```

Resposta esperada:

```json
{
  "error": false,
  "youtube_id": "T67WZx7CxY8",
  "title": "Titulo",
  "alt_title": "",
  "duration": 186,
  "file": "http://IP-OU-DOMINIO/youtube-api/public/download/T67WZx7CxY8.mp3",
  "uploaded_at": "20250814"
}
```

### Converter com offset

Usado para sincronizacao de audio:

```text
http://localhost/youtube-api/public/convert.php?youtubelink=https://www.youtube.com/watch?v=T67WZx7CxY8&startAt=35
```

Isso gera um cache separado por offset, por exemplo:

```text
T67WZx7CxY8_s35.mp3
```

## Integracao com MV_Youtube

Exemplo de configuracao no include:

```pawn
#define MVYOUTUBE_SEARCH_ENABLED
#define CONVERTER_PATH "http://143.20.0.136/youtube-api/public/"
#define CONVERTER_QUERY_PARAM "youtubelink"
#define API_KEY ""
```

Observacoes:

- `CONVERTER_PATH` precisa apontar para a pasta `public/`
- `search.php` e `convert.php` sao chamados a partir dessa base
- para o jogo, use sempre `IP publico` ou `dominio`, nao `localhost`

## Sobre sincronizacao

O `convert.php` aceita:

- `startAt`
- `endAt`

Isso permite que sistemas como JBL toquem o mesmo audio em pontos diferentes da faixa, gerando arquivos cacheados por offset.

## Erros comuns

### `API key not valid`

Sua `API_KEY` esta errada ou a `YouTube Data API v3` nao foi ativada.

### `404 Not Found`

O `CONVERTER_PATH` ou a pasta do projeto no XAMPP esta errada.

Confirme se o projeto esta em:

```text
C:\xampp\htdocs\youtube-api
```

e se a URL bate com isso.

### `The page needs to be reloaded`

Geralmente o `yt-dlp` nao conseguiu resolver o YouTube com sucesso.

Verifique:

- `cookies.txt`
- `Node.js`
- `yt-dlp.conf`
- `yt-dlp.exe`

### `Requested format is not available`

Normalmente indica problema de ambiente do `yt-dlp`, cookies ou runtime JS.

Confira:

- `yt-dlp` atualizado
- `Node.js` instalado
- `yt-dlp.conf`
- `cookies.txt`

### `ffprobe and ffmpeg not found`

Defina corretamente:

```env
FFMPEG_BIN_DIR="CAMINHO\\DA\\PASTA\\bin"
```

### Audio nao toca no jogo, mas a API responde

Quase sempre o campo `file` esta voltando com `localhost`.

Corrija:

```env
PUBLIC_URL="http://IP-OU-DOMINIO/youtube-api/public"
```

## Arquivos importantes

- [public/search.php](public/search.php)
- [public/convert.php](public/convert.php)
- [.env.example](.env.example)
- [composer.json](composer.json)

## Git

Arquivos sensiveis e temporarios nao devem ir para o GitHub:

- `.env`
- `cookies.txt`
- `vendor/`
- `public/download/*.mp3`
- `public/download/*.mp4`
- `public/logs/*.log`

O `.gitignore` do projeto ja cobre isso.

## Fluxo recomendado para producao

1. configurar a API localmente
2. validar `search.php`
3. validar `convert.php`
4. confirmar que o campo `file` retorna URL publica
5. integrar com `MV_Youtube`
6. testar no servidor com busca por nome e link

## Creditos

Base original:

- <https://github.com/MichaelBelgium/Youtube-API>

Com ajustes para:

- Windows/XAMPP
- `yt-dlp`
- `Node.js`
- `ffmpeg` explicito
- cache por `startAt` / `endAt`
- integracao com `MV_Youtube`
