<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IRC Chat Odaları & Canlı Görüntülü Görüşme</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Arial', sans-serif; }
        body { display: flex; height: 100vh; background: #f4f6f9; color: #333; }
        
        .sidebar { width: 260px; background: #2f3136; color: #fff; display: flex; flex-direction: column; overflow-y: auto; }
        .sidebar-header { padding: 20px; background: #202225; font-weight: bold; font-size: 18px; text-align: center; border-bottom: 1px solid #18191c; position: sticky; top: 0; z-index: 10; }
        .section-title { padding: 15px 10px 5px 15px; font-size: 12px; text-transform: uppercase; color: #8e9297; font-weight: bold; display: flex; justify-content: space-between; align-items: center; }
        
        .add-room-btn { background: none; border: none; color: #b9bbbe; cursor: pointer; font-size: 16px; font-weight: bold; }
        .add-room-btn:hover { color: #fff; }

        .list-item { padding: 8px 20px; cursor: pointer; display: flex; align-items: center; font-size: 14px; color: #b9bbbe; justify-content: space-between; }
        .list-item:hover, .list-item.active { background: #34373c; color: #fff; border-radius: 4px; margin: 0 8px; }
        
        .call-btn { background: #2ecc71; border: none; color: white; padding: 3px 8px; border-radius: 4px; font-size: 11px; cursor: pointer; display: none; font-weight: bold;}
        .list-item:hover .call-btn { display: block; }
        
        .dm-target-name { display: flex; flex-direction: column; cursor: pointer; flex: 1; }

        .main-chat { flex: 1; display: flex; flex-direction: column; background: #36393f; }
        .chat-header { height: 60px; background: #36393f; border-bottom: 1px solid #202225; display: flex; align-items: center; padding: 0 20px; color: #fff; font-weight: bold; font-size: 18px; }
        
        .video-container { display: none; background: #202225; padding: 15px; justify-content: center; gap: 15px; border-bottom: 1px solid #18191c; position: relative; }
        video { width: 280px; height: 210px; background: #000; border-radius: 8px; transform: scaleX(-1); border: 2px solid #4f545c; }
        .end-call-btn { position: absolute; bottom: 20px; background: #e74c3c; border: none; color: white; padding: 8px 20px; border-radius: 4px; cursor: pointer; font-weight: bold; }

        .messages-area { flex: 1; padding: 20px; overflow-y: auto; color: #dcddde; display: flex; flex-direction: column; gap: 15px; }
        .message { display: flex; flex-direction: column; }
        .message .meta { font-size: 12px; color: #72767d; margin-bottom: 4px; }
        .message .text { background: #40444b; padding: 10px 15px; border-radius: 8px; width: fit-content; max-width: 70%; color: #dcddde; }

        .input-area { padding: 20px; background: #36393f; position: sticky; bottom: 0; }
        .input-box-wrapper { display: flex; background: #40444b; border-radius: 8px; padding: 10px; }
        .input-box-wrapper input { flex: 1; background: transparent; border: none; color: #fff; font-size: 16px; outline: none; padding-left: 10px; }
        .input-box-wrapper button { background: #007bff; border: none; color: white; padding: 8px 20px; border-radius: 4px; cursor: pointer; font-weight: bold; }
        
        .logout-container { margin-top: auto; padding: 20px; border-top: 1px solid #202225; position: sticky; bottom: 0; background: #2f3136; }
        .logout-btn { width: 100%; background: #e74c3c; color: white; border: none; padding: 10px; border-radius: 4px; font-weight: bold; cursor: pointer; }
        .logout-btn:hover { background: #c0392b; }
    </style>
</head>
<body>

<div class="sidebar">
    <div class="sidebar-header" id="username-display">IRC Chat</div>
    
    <div class="section-title">
        <span>Kanallar</span>
        <button class="add-room-btn" id="add-room-btn" title="Yeni Oda Oluştur">+</button>
    </div>
    <div id="rooms-list"></div>

    <div class="section-title" id="room-users-title">Odadakiler (#genel)</div>
    <div id="room-users-list"></div>

    <div class="section-title">Genel Çevrim içi (Tıkla ve DM At)</div>
    <div id="global-users-list"></div>

    <div class="logout-container">
        <button class="logout-btn" id="logout-btn">Çıkış Yap</button>
    </div>
</div>

<div class="main-chat">
    <div class="chat-header">
        <span id="current-room-title">#genel</span>
    </div>
    
    <div class="video-container" id="video-box">
        <video id="localVideo" autoplay playsinline muted></video>
        <video id="remoteVideo" autoplay playsinline></video>
        <button class="end-call-btn" id="disconnect-call-btn">Görüşmeyi Sonlandır</button>
    </div>

    <div class="messages-area" id="messages-display"></div>

    <div class="input-area">
        <div class="input-box-wrapper">
            <input type="text" id="message-input" placeholder="#genel odasına mesaj gönder...">
            <button id="send-btn">Gönder</button>
        </div>
    </div>
</div>

<script>
    const currentUser = JSON.parse(localStorage.getItem('user'));
    if (!currentUser) window.location.href = 'index.php';
    else document.getElementById('username-display').innerText = "👤 " + currentUser.username;

    const script = document.createElement('script');
    script.src = "http://localhost:5000/socket.io/socket.io.js";
    script.onload = () => {
        const socket = io("http://localhost:5000");
        let currentRoom = "#genel";
        let isPrivateChat = false; 
        let activeDMTargetId = null; 

        let localStream;
        let peerConnection;
        let activeCallTarget = null;
        const rtcConfig = { iceServers: [{ urls: "stun:stun.l.google.com:19302" }] };

        socket.emit('user_connected', currentUser);

        function renderRooms(roomList) {
            const roomsDiv = document.getElementById('rooms-list');
            roomsDiv.innerHTML = "";
            roomList.forEach(room => {
                const isActive = (!isPrivateChat && room === currentRoom) ? "active" : "";
                roomsDiv.innerHTML += `<div class="list-item ${isActive}" data-room="${room}"><span>${room}</span></div>`;
            });
            
            document.querySelectorAll('#rooms-list .list-item').forEach(item => {
                item.addEventListener('click', () => {
                    isPrivateChat = false;
                    activeDMTargetId = null;
                    document.querySelectorAll('.list-item').forEach(i => i.classList.remove('active'));
                    item.classList.add('active');
                    currentRoom = item.getAttribute('data-room');
                    document.getElementById('current-room-title').innerText = currentRoom;
                    document.getElementById('room-users-title').innerText = `Odadakiler (${currentRoom})`;
                    document.getElementById('message-input').placeholder = `${currentRoom} odasına mesaj gönder...`;
                    
                    socket.emit('join_room', currentRoom);
                });
            });
        }

        let allRooms = [];
        socket.on('init_rooms', (rooms) => {
            allRooms = rooms;
            if(!allRooms.includes("#genel")) allRooms.unshift("#genel");
            renderRooms(allRooms);
            socket.emit('join_room', currentRoom);
        });

        socket.on('room_created', (newRoom) => {
            if(!allRooms.includes(newRoom)) {
                allRooms.push(newRoom);
                renderRooms(allRooms);
            }
        });

        socket.on('error_message', (msg) => { alert(msg); });

        document.getElementById('add-room-btn').addEventListener('click', () => {
            const newRoomName = prompt("Oluşturmak istediğiniz oda adını yazın:");
            if(newRoomName && newRoomName.trim() !== "") {
                socket.emit('create_room', newRoomName);
            }
        });

        // ÇEVRİM İÇİ LİSTESİ - TIKLANDIĞINDA DM BAŞLATMA ALTYAPISI
        socket.on('update_online_users', (userList) => {
            const globalListDiv = document.getElementById('global-users-list');
            globalListDiv.innerHTML = "";
            
            userList.forEach(user => {
                if (user.username === currentUser.username) {
                    globalListDiv.innerHTML += `<div class="list-item" style="opacity: 0.6; cursor: default;"><span>👤 ${user.username} (Siz)</span></div>`;
                } else {
                    const isActiveDM = (isPrivateChat && activeDMTargetId == user.id) ? "active" : "";
                    globalListDiv.innerHTML += `
                        <div class="list-item ${isActiveDM}" id="user-dm-${user.id}">
                            <div class="dm-target-name" onclick="startPrivateChat('${user.id}', '${user.username}')">
                                <span>🟢 ${user.username}</span>
                            </div>
                            <button class="call-btn" onclick="startVideoCall('${user.username}')">Ara</button>
                        </div>`;
                }
            });
        });

        // GİZLİ DM PENCERESİNİ AÇAN FONKSİYON
        window.startPrivateChat = (targetId, targetUsername) => {
            isPrivateChat = true;
            activeDMTargetId = targetId;
            currentRoom = 'private_' + targetId;

            document.querySelectorAll('.list-item').forEach(i => i.classList.remove('active'));
            const userItem = document.getElementById(`user-dm-${targetId}`);
            if(userItem) userItem.classList.add('active');

            document.getElementById('current-room-title').innerText = `🔒 ${targetUsername} ile Özel Mesajlaşma`;
            document.getElementById('room-users-title').innerText = `Odadakiler (Gizli Oda)`;
            document.getElementById('room-users-list').innerHTML = `<div class="list-item" style="cursor: default;"><span>🔒 Sadece İkiniz</span></div>`;
            document.getElementById('message-input').placeholder = `${targetUsername} kullanıcısına gizli mesaj gönder...`;

            socket.emit('join_private_chat', targetId);
        };

        socket.on('update_room_users', (roomUserList) => {
            if (isPrivateChat) return; // DM esnasında oda listesini ezme
            const roomListDiv = document.getElementById('room-users-list');
            roomListDiv.innerHTML = "";
            roomUserList.forEach(user => {
                const prefix = user.username === currentUser.username ? "👤 " : "💬 ";
                const suffix = user.username === currentUser.username ? " (Siz)" : "";
                roomListDiv.innerHTML += `<div class="list-item" style="cursor: default;"><span>${prefix}${user.username}${suffix}</span></div>`;
            });
        });

        socket.on('room_history', (messages) => {
            const display = document.getElementById('messages-display');
            display.innerHTML = "";
            messages.forEach(msg => {
                const time = new Date(msg.sent_at).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
                display.innerHTML += `<div class="message"><div class="meta"><b>${msg.username}</b> • ${time}</div><div class="text">${msg.message_text}</div></div>`;
            });
            display.scrollTop = display.scrollHeight;
        });

        socket.on('receive_message', (msg) => {
            if (!isPrivateChat && msg.roomName === currentRoom) {
                const display = document.getElementById('messages-display');
                const time = new Date(msg.sent_at).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
                display.innerHTML += `<div class="message"><div class="meta"><b>${msg.username}</b> • ${time}</div><div class="text">${msg.message_text}</div></div>`;
                display.scrollTop = display.scrollHeight;
            }
        });

        // ANLIK GİZLİ MESAJ ALINDIĞINDA VEYA GÖNDERİLDİĞİNDE
        socket.on('receive_private_message', (msg) => {
            // Eğer o an o kişiyle DM penceremiz açıksa ekrana bas
            if (isPrivateChat && (msg.senderId == activeDMTargetId || msg.username === currentUser.username)) {
                const display = document.getElementById('messages-display');
                const time = new Date(msg.sent_at).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
                display.innerHTML += `<div class="message"><div class="meta"><b>🔒 ${msg.username}</b> • ${time}</div><div class="text" style="border-left: 3px solid #e67e22;">${msg.message_text}</div></div>`;
                display.scrollTop = display.scrollHeight;
            } else if (msg.username !== currentUser.username) {
                // Başka biri bize DM attıysa ama penceresi açık değilse uyarı verelim
                alert(`📩 ${msg.username} isimli kullanıcıdan yeni bir özel mesajınız var!`);
            }
        });

        const sendBtn = document.getElementById('send-btn');
        const msgInput = document.getElementById('message-input');
        function sendMessage() {
            const text = msgInput.value.trim();
            if(text === "") return;

            if (isPrivateChat) {
                // Gizli mesaj fırlat
                socket.emit('send_private_message', { targetUserId: activeDMTargetId, messageText: text });
            } else {
                // Normal oda mesajı fırlat
                socket.emit('send_room_message', { roomName: currentRoom, messageText: text });
            }
            msgInput.value = "";
        }
        sendBtn.addEventListener('click', sendMessage);
        msgInput.addEventListener('keypress', (e) => { if(e.key === 'Enter') sendMessage(); });

        // WEBRTC SIGNALING
        window.startVideoCall = async (targetUsername) => {
            activeCallTarget = targetUsername; 
            document.getElementById('video-box').style.display = 'flex';
            try {
                localStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: true });
                document.getElementById('localVideo').srcObject = localStream;
                peerConnection = new RTCPeerConnection(rtcConfig);
                localStream.getTracks().forEach(track => peerConnection.addTrack(track, localStream));
                peerConnection.ontrack = (event) => { document.getElementById('remoteVideo').srcObject = event.streams[0]; };
                peerConnection.onicecandidate = (event) => {
                    if (event.candidate) { socket.emit('ice_candidate', { targetUsername: targetUsername, candidate: event.candidate }); }
                };
                const offer = await peerConnection.createOffer();
                await peerConnection.setLocalDescription(offer);
                socket.emit('call_user', { targetUsername: targetUsername, offer: offer });
            } catch (err) {
                alert("Kamera/Mikrofon bulunamadı!");
                document.getElementById('video-box').style.display = 'none';
            }
        };

        socket.on('incoming_call', async (data) => {
            const accept = confirm(`${data.fromUsername} görüntülü görüşmek istiyor. Kabul ediyor musunuz?`);
            if (!accept) return;
            activeCallTarget = data.fromUsername;
            document.getElementById('video-box').style.display = 'flex';
            try {
                localStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: true });
                document.getElementById('localVideo').srcObject = localStream;
                peerConnection = new RTCPeerConnection(rtcConfig);
                localStream.getTracks().forEach(track => peerConnection.addTrack(track, localStream));
                peerConnection.ontrack = (event) => { document.getElementById('remoteVideo').srcObject = event.streams[0]; };
                peerConnection.onicecandidate = (event) => {
                    if (event.candidate) { socket.emit('ice_candidate', { targetUsername: data.fromUsername, candidate: event.candidate }); }
                };
                await peerConnection.setRemoteDescription(new RTCSessionDescription(data.offer));
                const answer = await peerConnection.createAnswer();
                await peerConnection.setLocalDescription(answer);
                socket.emit('answer_call', { targetUsername: data.fromUsername, answer });
            } catch(e) { alert("Kameraya ulaşılamadı."); }
        });

        socket.on('call_answered', async (data) => { await peerConnection.setRemoteDescription(new RTCSessionDescription(data.answer)); });
        socket.on('receive_ice_candidate', async (data) => { if (peerConnection) { await peerConnection.addIceCandidate(new RTCIceCandidate(data.candidate)); } });

        function closeCall() {
            document.getElementById('video-box').style.display = 'none';
            if (localStream) localStream.getTracks().forEach(track => track.stop());
            if (peerConnection) peerConnection.close();
            document.getElementById('localVideo').srcObject = null;
            document.getElementById('remoteVideo').srcObject = null;
        }

        document.getElementById('disconnect-call-btn').addEventListener('click', () => {
            if (activeCallTarget) socket.emit('end_call', { targetUsername: activeCallTarget });
            closeCall();
        });

        socket.on('call_ended', () => { alert("Görüşme sonlandırıldı."); closeCall(); });

        document.getElementById('logout-btn').addEventListener('click', () => {
            if (confirm("Çıkış yapmak istiyor musunuz?")) {
                localStorage.removeItem('user');
                socket.disconnect();
                window.location.href = 'index.php';
            }
        });
    };
    document.head.appendChild(script);
</script>

</body>
</html>