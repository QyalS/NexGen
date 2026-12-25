function switchView(viewId) {
    document.querySelectorAll('.auth-screen, .auth-split, .auth-card-screen').forEach(el => el.classList.remove('active'));
    document.getElementById('app-dashboard').classList.add('hidden');
    const target=document.getElementById(viewId); if(target) target.classList.add('active');
}
function openStaffAdminLogin(mode='staff') { switchView('view-staff-login'); const el=document.getElementById('staff-login-id'); el.value=mode==='admin'?'ADM01':''; updateStaffAdminVisual(el.value); }
function openStaffAdminRegister() { switchView('view-staff-register'); }
function updateStaffAdminVisual(rawId) {
    const visual=document.getElementById('staff-admin-visual'), badge=document.getElementById('login-role-badge'), desc=document.getElementById('login-role-desc');
    const admin=(rawId||'').trim().toUpperCase().startsWith('ADM'); visual.classList.toggle('login-visual-admin',admin); visual.classList.toggle('login-visual-staff',!admin);
    badge.textContent=admin?'ADMIN LOGIN':'STAFF LOGIN'; desc.textContent=admin?'Monitor gross sales, order logs, and customer feedback reports.':'Manage menu availability, hidden items, and live order preparation.';
}
async function handleLogin(e, role) {
    e.preventDefault(); const login=document.getElementById('cust-login-id').value.trim(), password=document.getElementById('cust-login-pass').value;
    try { const result=await api('login',{login,password}); if(result.user.role!=='customer') throw new Error('Please use Staff / Admin login.'); currentUser=result.user; await startUserDashboard(); }
    catch(err){alert(err.message);}
}
async function handleStaffAdminLogin(e) {
    e.preventDefault(); const login=document.getElementById('staff-login-id').value.trim().toUpperCase(), password=document.getElementById('staff-login-pass').value;
    try { const result=await api('login',{login,password}); if(!['staff','admin'].includes(result.user.role)) throw new Error('Please use User login.'); currentUser=result.user; await startUserDashboard(); }
    catch(err){alert(err.message);}
}
async function handleRegister(e, role) {
    e.preventDefault(); const fields=[...e.target.querySelectorAll('input')];
    const name=fields[0].value.trim(), password=fields[1].value, login=fields[2].value.trim(), confirm=fields[3].value, staff_code=role==='staff'?fields[4].value.trim().toUpperCase():'';
    try { const r=await api('register',{name,password,login,confirm,role,staff_code}); alert(r.message); e.target.reset(); switchView(role==='customer'?'view-user-login':'view-staff-login'); }
    catch(err){alert(err.message);}
}
let selectedOtpChannel = 'email';

function selectOtpChannel(channel, button) {
    selectedOtpChannel = channel;
    document.querySelectorAll('#otp-channel-options .opt-btn').forEach(el => el.classList.toggle('active', el === button));
}

async function sendOtpNotice() {
    const identity = document.getElementById('reset-identity').value.trim();
    const button = document.getElementById('send-otp-button');
    const message = document.getElementById('forgot-password-message');
    if (!identity) { alert('Enter your registered email or phone number first.'); return; }
    button.disabled = true;
    button.textContent = 'Sending...';
    message.textContent = '';
    try {
        const result = await api('request_password_otp', { identity, channel: selectedOtpChannel });
        message.textContent = result.message || 'OTP sent. Check your inbox or phone.';
        document.getElementById('reset-otp').focus();
    } catch (err) {
        message.textContent = err.message;
    } finally {
        button.disabled = false;
        button.textContent = 'Send OTP';
    }
}

async function handlePasswordReset(e) {
    e.preventDefault();
    const identity = document.getElementById('reset-identity').value.trim();
    const otp = document.getElementById('reset-otp').value.trim();
    const password = document.getElementById('reset-new-password').value;
    const confirm = document.getElementById('reset-confirm-password').value;
    const message = document.getElementById('forgot-password-message');
    if (password.length < 8) { message.textContent = 'Password must be at least 8 characters.'; return; }
    if (password !== confirm) { message.textContent = 'New passwords do not match.'; return; }
    try {
        const result = await api('reset_password', { identity, channel: selectedOtpChannel, otp, password, confirm });
        message.textContent = result.message || 'Password updated. You can now log in.';
        e.target.reset();
        selectedOtpChannel = 'email';
        document.querySelectorAll('#otp-channel-options .opt-btn').forEach(el => el.classList.toggle('active', el.dataset.channel === 'email'));
        setTimeout(() => switchView('view-user-login'), 1200);
    } catch (err) {
        message.textContent = err.message;
    }
}
async function logout(){try{await api('logout');}catch(e){} currentUser=null;cart=[];menuItems=[];switchView('view-home');}
async function startUserDashboard(){
    currentRole=currentUser.role;
    try { await loadMenu(); await launchDashboard(currentRole); }
    catch(err){alert(err.message);}
}
