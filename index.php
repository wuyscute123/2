<?php
session_start();

// Tài khoản đăng nhập (obfuscate nhẹ)
$valid_users = [
    'admin' => 'Wuyscute123',
    'Wuys' => 'Wuyscute123'
];

// Xử lý login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    
    if (isset($valid_users[$username]) && $valid_users[$username] === $password) {
        $_SESSION['logged_in'] = true;
        $_SESSION['username'] = $username;
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Sai tài khoản hoặc mật khẩu']);
    }
    exit;
}

// Kiểm tra đăng nhập cho API
function requireLogin() {
    if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }
}

// API: Lấy danh sách nhạc từ thư mục /music
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['api']) && $_GET['api'] === 'getMusic') {
    requireLogin();
    
    $musicPath = __DIR__ . '/music';
    $result = [
        'albums' => [],
        'singles' => []
    ];
    
    if (!is_dir($musicPath)) {
        mkdir($musicPath, 0777, true);
        echo json_encode($result);
        exit;
    }
    
    $items = scandir($musicPath);
    $supportedExt = ['mp3', 'wav', 'flac', 'm4a', 'ogg'];
    
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        
        $fullPath = $musicPath . '/' . $item;
        
        if (is_dir($fullPath)) {
            // Đây là album (thư mục con)
            $tracks = [];
            $files = scandir($fullPath);
            foreach ($files as $file) {
                $ext = pathinfo($file, PATHINFO_EXTENSION);
                if (in_array(strtolower($ext), $supportedExt)) {
                    $tracks[] = [
                        'title' => pathinfo($file, PATHINFO_FILENAME),
                        'url' => "/music/$item/" . rawurlencode($file),
                        'duration' => 0 // Có thể dùng getid3 để lấy duration thực
                    ];
                }
            }
            if (count($tracks) > 0) {
                $result['albums'][] = [
                    'name' => $item,
                    'cover' => '📀',
                    'tracks' => $tracks
                ];
            }
        } else {
            // File đơn lẻ
            $ext = pathinfo($item, PATHINFO_EXTENSION);
            if (in_array(strtolower($ext), $supportedExt)) {
                $result['singles'][] = [
                    'title' => pathinfo($item, PATHINFO_FILENAME),
                    'url' => "/music/" . rawurlencode($item),
                    'duration' => 0,
                    'albumName' => 'Bài đơn lẻ'
                ];
            }
        }
    }
    
    header('Content-Type: application/json');
    echo json_encode($result);
    exit;
}

// Nếu không phải API request, trả về HTML
if (!isset($_GET['api'])) {
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>🎵 LocalMusic Player - Stream từ thư mục /music</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            background: linear-gradient(135deg, #0b0f1c 0%, #1a1f2e 100%);
            font-family: 'Segoe UI', system-ui, sans-serif;
            min-height: 100vh;
            padding: 20px;
        }
        .login-overlay {
            position: fixed;
            inset: 0;
            background: rgba(8, 12, 24, 0.95);
            backdrop-filter: blur(12px);
            z-index: 1000;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        .login-card {
            background: rgba(25, 30, 45, 0.95);
            border-radius: 2rem;
            padding: 2rem;
            width: 90%;
            max-width: 400px;
            text-align: center;
            border: 1px solid rgba(255,255,255,0.1);
        }
        .login-card h2 { color: white; margin-bottom: 0.5rem; }
        .input-group { margin-bottom: 1rem; text-align: left; }
        .input-group label { color: #cbd5ff; font-size: 0.8rem; display: block; margin-bottom: 5px; }
        .input-group input {
            width: 100%;
            background: rgba(0,0,0,0.4);
            border: 1px solid #334155;
            padding: 12px 16px;
            border-radius: 60px;
            color: white;
        }
        .login-btn {
            background: linear-gradient(100deg, #8b5cf6, #c084fc);
            border: none;
            width: 100%;
            padding: 12px;
            border-radius: 60px;
            color: white;
            font-weight: bold;
            cursor: pointer;
        }
        .error-msg { color: #ff9e8f; font-size: 0.8rem; margin-top: 12px; }
        .app { display: none; max-width: 1300px; margin: 0 auto; }
        .app-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        .logo h1 {
            background: linear-gradient(135deg, #E9D8FD, #C084FC);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }
        .user-badge {
            background: #1e293b;
            padding: 8px 16px;
            border-radius: 40px;
            color: white;
        }
        .logout-btn {
            background: none;
            border: 1px solid #475569;
            color: white;
            padding: 4px 12px;
            border-radius: 30px;
            margin-left: 10px;
            cursor: pointer;
        }
        .music-layout {
            display: flex;
            flex-wrap: wrap;
            gap: 2rem;
        }
        .albums-panel, .tracks-panel {
            background: rgba(15,20,34,0.6);
            backdrop-filter: blur(4px);
            border-radius: 1.5rem;
            padding: 1.2rem;
        }
        .albums-panel { flex: 1; min-width: 260px; }
        .tracks-panel { flex: 2.5; min-width: 300px; }
        .section-title {
            font-size: 1.3rem;
            font-weight: 600;
            color: white;
            border-left: 4px solid #c084fc;
            padding-left: 12px;
            margin-bottom: 1rem;
        }
        .album-grid, .track-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            max-height: 500px;
            overflow-y: auto;
        }
        .album-item, .track-item {
            background: #0f1422cc;
            border-radius: 1rem;
            padding: 12px 16px;
            cursor: pointer;
            transition: 0.2s;
        }
        .album-item.active { background: #2d2a5e; border: 1px solid #a78bfa; }
        .track-item.playing { background: #2d2660; border-left: 3px solid #c084fc; }
        .now-playing-bar {
            margin-top: 2rem;
            background: #0b0f1ae0;
            backdrop-filter: blur(20px);
            border-radius: 2rem;
            padding: 1rem;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 1rem;
        }
        .player-controls { display: flex; gap: 15px; }
        .ctrl-btn {
            background: #2a2f42;
            border: none;
            width: 44px;
            height: 44px;
            border-radius: 50%;
            cursor: pointer;
            font-size: 1.2rem;
        }
        .progress-area { flex: 2; min-width: 200px; }
        .time-slider { width: 100%; }
        @media (max-width: 768px) {
            .now-playing-bar { flex-direction: column; }
        }
    </style>
</head>
<body>

<div id="loginOverlay" class="login-overlay">
    <div class="login-card">
        <h2>🎧 Local Music Server</h2>
        <p>Đăng nhập để nghe nhạc từ thư mục /music</p>
        <div class="input-group">
            <label>Tài khoản</label>
            <input type="text" id="loginUsername" placeholder="admin / Wuys">
        </div>
        <div class="input-group">
            <label>Mật khẩu</label>
            <input type="password" id="loginPassword" placeholder="••••••">
        </div>
        <button class="login-btn" id="doLoginBtn">🎵 Đăng nhập</button>
        <div id="loginError" class="error-msg"></div>
    </div>
</div>

<div id="musicApp" class="app">
    <div class="app-header">
        <div class="logo"><h1>📀 LocalFlow</h1></div>
        <div class="user-badge">
            👤 <span id="currentUser">admin</span>
            <button id="logoutBtn" class="logout-btn">Đăng xuất</button>
        </div>
    </div>
    <div class="music-layout">
        <div class="albums-panel">
            <div class="section-title">📀 Album / Thư mục</div>
            <div id="albumContainer" class="album-grid"></div>
        </div>
        <div class="tracks-panel">
            <div class="section-title" id="currentAlbumTitle">🎵 Tất cả bài hát</div>
            <div id="trackListContainer" class="track-list"></div>
        </div>
    </div>
    <div class="now-playing-bar">
        <div class="track-info">
            <div id="nowPlayingTitle" style="color:white; font-weight:600;">Chưa chọn bài</div>
            <div id="nowPlayingAlbum" style="color:#9aa2c0; font-size:0.8rem;">—</div>
        </div>
        <div class="player-controls">
            <button class="ctrl-btn" id="prevBtn">⏮️</button>
            <button class="ctrl-btn" id="playPauseBtn">▶️</button>
            <button class="ctrl-btn" id="nextBtn">⏭️</button>
        </div>
        <div class="progress-area">
            <input type="range" id="progressSlider" class="time-slider" value="0" step="0.01" style="width:100%">
            <div style="display:flex; justify-content:space-between; color:#b9c2e0; font-size:0.7rem;">
                <span id="currentTime">0:00</span>
                <span id="durationTime">0:00</span>
            </div>
        </div>
        <div>
            <input type="range" id="volumeSlider" min="0" max="1" step="0.01" value="0.7" style="width:100px">
        </div>
    </div>
</div>

<script>
// Frontend JavaScript - Gọi API PHP thực tế
const API_URL = window.location.pathname;
let currentUser = null;
let musicData = { albums: [], singles: [] };
let allTracks = [];
let albumsMap = new Map();
let currentAlbum = "✨ Tất cả bài hát";
let currentTrackList = [];
let currentTrackIndex = 0;
let audio = new Audio();
let isPlaying = false;

// Helper functions
function formatTime(sec) {
    if (isNaN(sec)) return "0:00";
    let mins = Math.floor(sec / 60);
    let remainSec = Math.floor(sec % 60);
    return `${mins}:${remainSec < 10 ? '0'+remainSec : remainSec}`;
}

async function fetchMusic() {
    const response = await fetch(`${API_URL}?api=getMusic`);
    if (!response.ok) throw new Error('Unauthorized');
    musicData = await response.json();
    
    albumsMap.clear();
    allTracks = [];
    
    // Xử lý albums
    for (let alb of musicData.albums) {
        let tracks = alb.tracks.map(t => ({ ...t, albumName: alb.name }));
        albumsMap.set(alb.name, tracks);
        allTracks.push(...tracks);
    }
    
    // Xử lý singles
    if (musicData.singles && musicData.singles.length) {
        albumsMap.set("📁 Bài đơn lẻ", musicData.singles);
        allTracks.push(...musicData.singles);
    }
    
    albumsMap.set("✨ Tất cả bài hát", [...allTracks]);
    renderAlbums();
    setCurrentAlbum("✨ Tất cả bài hát");
}

function renderAlbums() {
    const container = document.getElementById('albumContainer');
    let albumNames = Array.from(albumsMap.keys());
    albumNames.sort((a,b) => {
        if(a === "✨ Tất cả bài hát") return -1;
        if(b === "✨ Tất cả bài hát") return 1;
        if(a === "📁 Bài đơn lẻ") return -1;
        if(b === "📁 Bài đơn lẻ") return 1;
        return a.localeCompare(b);
    });
    
    container.innerHTML = '';
    for(let name of albumNames) {
        let tracks = albumsMap.get(name);
        let icon = name === "✨ Tất cả bài hát" ? "🌟" : (name === "📁 Bài đơn lẻ" ? "🎵" : "💿");
        let div = document.createElement('div');
        div.className = `album-item ${currentAlbum === name ? 'active' : ''}`;
        div.innerHTML = `<div><strong>${icon} ${escapeHtml(name)}</strong><br><small style="color:#99a2c2">${tracks.length} bài</small></div>`;
        div.onclick = () => setCurrentAlbum(name);
        container.appendChild(div);
    }
}

function setCurrentAlbum(albumName) {
    currentAlbum = albumName;
    renderAlbums();
    currentTrackList = albumsMap.get(albumName) || [];
    currentTrackIndex = 0;
    renderTracks();
    document.getElementById('currentAlbumTitle').innerHTML = `🎵 ${albumName}`;
}

function renderTracks() {
    const container = document.getElementById('trackListContainer');
    container.innerHTML = '';
    currentTrackList.forEach((track, idx) => {
        let isCurr = audio.src && audio.src.includes(encodeURIComponent(track.url)) && currentTrackIndex === idx;
        let div = document.createElement('div');
        div.className = `track-item ${isCurr ? 'playing' : ''}`;
        div.innerHTML = `<div><span>🎶 ${escapeHtml(track.title)}</span> ${isCurr ? '<span style="background:#8b5cf6; padding:2px 6px; border-radius:20px; font-size:0.7rem;">Đang phát</span>' : ''}</div>
                        <div style="font-size:0.7rem; color:#7c85aa;">${formatTime(track.duration || 0)}</div>`;
        div.onclick = () => playTrackFromList(currentTrackList, idx);
        container.appendChild(div);
    });
}

async function playTrackFromList(tracks, index) {
    if (!tracks || index >= tracks.length) return;
    currentTrackList = tracks;
    currentTrackIndex = index;
    let track = currentTrackList[currentTrackIndex];
    if (!track || !track.url) return;
    
    audio.pause();
    audio.src = track.url;
    audio.load();
    
    await new Promise(resolve => {
        audio.addEventListener('loadedmetadata', resolve, { once: true });
        if (audio.readyState >= 1) resolve();
    });
    
    audio.volume = document.getElementById('volumeSlider').value;
    audio.play().catch(e => console.log(e));
    isPlaying = true;
    updatePlayPauseIcon();
    updateNowPlayingInfo(track);
    renderTracks();
    
    audio.ontimeupdate = () => {
        if (audio.duration) {
            document.getElementById('progressSlider').value = (audio.currentTime / audio.duration) * 100;
            document.getElementById('currentTime').innerText = formatTime(audio.currentTime);
        }
    };
    audio.onloadedmetadata = () => {
        document.getElementById('durationTime').innerText = formatTime(audio.duration);
    };
    audio.onended = () => nextTrack();
}

function updateNowPlayingInfo(track) {
    document.getElementById('nowPlayingTitle').innerText = track.title;
    document.getElementById('nowPlayingAlbum').innerText = track.albumName || "Album";
}

function updatePlayPauseIcon() {
    document.getElementById('playPauseBtn').innerText = isPlaying ? "⏸️" : "▶️";
}

function playPause() {
    if (audio.src) {
        if (isPlaying) {
            audio.pause();
            isPlaying = false;
        } else {
            audio.play();
            isPlaying = true;
        }
        updatePlayPauseIcon();
    } else if (currentTrackList.length) {
        playTrackFromList(currentTrackList, currentTrackIndex);
    }
}

function nextTrack() {
    if (!currentTrackList.length) return;
    let newIdx = (currentTrackIndex + 1) % currentTrackList.length;
    playTrackFromList(currentTrackList, newIdx);
}

function prevTrack() {
    if (!currentTrackList.length) return;
    let newIdx = (currentTrackIndex - 1 + currentTrackList.length) % currentTrackList.length;
    playTrackFromList(currentTrackList, newIdx);
}

function escapeHtml(str) {
    return str.replace(/[&<>]/g, function(m) {
        if (m === '&') return '&amp;';
        if (m === '<') return '&lt;';
        if (m === '>') return '&gt;';
        return m;
    });
}

// Login
async function doLogin(username, password) {
    const response = await fetch(API_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=login&username=${encodeURIComponent(username)}&password=${encodeURIComponent(password)}`
    });
    const result = await response.json();
    
    if (result.success) {
        currentUser = username;
        document.getElementById('loginOverlay').style.display = 'none';
        document.getElementById('musicApp').style.display = 'block';
        document.getElementById('currentUser').innerText = username;
        await fetchMusic();
        audio.addEventListener('play', () => { isPlaying = true; updatePlayPauseIcon(); });
        audio.addEventListener('pause', () => { isPlaying = false; updatePlayPauseIcon(); });
    } else {
        document.getElementById('loginError').innerText = result.error || 'Sai tài khoản hoặc mật khẩu';
    }
}

// Event listeners
document.getElementById('doLoginBtn').onclick = () => {
    let user = document.getElementById('loginUsername').value.trim();
    let pass = document.getElementById('loginPassword').value;
    doLogin(user, pass);
};
document.getElementById('logoutBtn').onclick = () => {
    currentUser = null;
    audio.pause();
    document.getElementById('musicApp').style.display = 'none';
    document.getElementById('loginOverlay').style.display = 'flex';
    document.getElementById('loginUsername').value = '';
    document.getElementById('loginPassword').value = '';
};
document.getElementById('playPauseBtn').onclick = playPause;
document.getElementById('nextBtn').onclick = nextTrack;
document.getElementById('prevBtn').onclick = prevTrack;
document.getElementById('progressSlider').oninput = (e) => {
    if (audio.duration) audio.currentTime = (e.target.value / 100) * audio.duration;
};
document.getElementById('volumeSlider').oninput = (e) => audio.volume = e.target.value;
</script>
</body>
</html>
<?php } ?>
