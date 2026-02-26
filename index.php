<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Scanner | Final Version</title>
    <style>
        :root {
            --bg-deep: #050505;
            --glass-bg: rgba(20, 20, 22, 0.85);
            --glass-border: rgba(255, 255, 255, 0.1);
            --text-main: #fcfcfc;
            --text-dim: #a1a1aa;
            --saffron-accent: #f59e0b;
            --profit-green: #10b981;
            --stop-red: #ef4444;
            --radius-xl: 20px;
            --radius-md: 12px;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, sans-serif; }

        body {
            background-color: var(--bg-deep);
            color: var(--text-main);
            padding: 0 0 100px 0;
            -webkit-font-smoothing: antialiased;
        }

        #scanProgressBar {
            height: 4px; width: 0%; background: var(--saffron-accent); 
            position: fixed; top: 0; left: 0; z-index: 9999; transition: width 0.1s linear;
        }

        header {
            position: sticky; top: 0; z-index: 1000;
            background: rgba(5, 5, 5, 0.9); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px);
            padding: 20px; border-bottom: 1px solid var(--glass-border);
            display: flex; justify-content: space-between; align-items: center;
        }
        
        h1 { font-size: 22px; font-weight: 800; color: var(--text-main); margin-bottom: 4px; }
        .subtitle { font-size: 12px; color: var(--text-dim); font-weight: 600; text-transform: uppercase; }

        .pulse-ring {
            width: 12px; height: 12px; border-radius: 50%; background: #3f3f46;
        }
        .pulse-ring.active {
            background: var(--profit-green);
            box-shadow: 0 0 10px var(--profit-green);
        }
        .pulse-ring.error {
            background: var(--stop-red);
            box-shadow: 0 0 10px var(--stop-red);
        }

        .feed-container { padding: 20px; display: flex; flex-direction: column; gap: 16px; }

        .sniper-card {
            background: var(--glass-bg); border: 1px solid var(--glass-border);
            border-radius: var(--radius-xl); padding: 20px; box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
        }

        .card-top { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--glass-border); padding-bottom: 15px; margin-bottom: 15px; }
        .coin-symbol { font-size: 20px; font-weight: 800; color: var(--saffron-accent); }
        .coin-name { font-size: 12px; color: var(--text-dim); margin-top: 4px; }
        .pump-badge { background: rgba(16, 185, 129, 0.15); color: var(--profit-green); padding: 6px 10px; border-radius: 8px; font-weight: 800; font-size: 14px; }

        .data-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 15px; }
        .data-box { background: rgba(0,0,0,0.5); padding: 12px; border-radius: var(--radius-md); border: 1px solid var(--glass-border); }
        .data-label { font-size: 10px; color: var(--text-dim); text-transform: uppercase; font-weight: 700; margin-bottom: 4px; }
        .data-value { font-size: 14px; font-weight: 700; font-family: monospace; }
        .c-green { color: var(--profit-green); }

        .actions { display: flex; gap: 10px; }
        .btn {
            flex: 1; padding: 14px; border-radius: var(--radius-md); font-size: 14px; font-weight: 700;
            border: none; cursor: pointer; display: flex; justify-content: center; align-items: center;
        }
        .btn-snipe { background: var(--saffron-accent); color: #000; }
        .btn-chart { background: transparent; border: 1px solid var(--glass-border); color: var(--text-main); text-decoration: none; }

        .bottom-dock {
            position: fixed; bottom: 0; left: 0; width: 100%; padding: 15px 20px 25px 20px;
            background: linear-gradient(to top, #000 70%, transparent); z-index: 1000; display: flex; justify-content: center;
        }
        .master-switch {
            width: 100%; max-width: 400px; padding: 18px; border-radius: 100px; border: none;
            font-size: 15px; font-weight: 800; background: #fff; color: #000; cursor: pointer;
        }
        .master-switch.active { background: var(--stop-red); color: #fff; }
        
        .system-msg { text-align: center; color: var(--text-dim); font-size: 14px; margin-top: 30px; line-height: 1.5; }
        .error-msg { color: var(--stop-red); font-weight: bold; }
    </style>
</head>
<body>

    <div id="scanProgressBar"></div>

    <header>
        <div>
            <h1>Live Scanner</h1>
            <div class="subtitle" id="topStatus">Status: Offline</div>
        </div>
        <div class="pulse-ring" id="statusPulse"></div>
    </header>

    <div class="feed-container" id="feedContainer">
        <div class="system-msg">Scanner is idle.<br>Press Initialize to begin data feed.</div>
    </div>

    <div class="bottom-dock">
        <button class="master-switch" id="masterSwitch">INITIALIZE SCANNER</button>
    </div>

    <script>
        // CORE CONFIGURATION
        const API_URL = 'https://api.dexscreener.com/latest/dex/search?q=pump'; 
        const SCAN_CYCLE_MS = 4000; // 4 seconds (Extremely safe to prevent bans)
        
        // PROFIT FILTERS
        const MIN_LIQ = 5000; 
        const MIN_VOL = 10000;   
        const MIN_PUMP = 5; 

        let scanTimer = null;
        let progressTimer = null;
        let isRunning = false;
        let knownTokens = new Set();
        let currentHash = "";

        const masterSwitch = document.getElementById('masterSwitch');
        const statusPulse = document.getElementById('statusPulse');
        const topStatus = document.getElementById('topStatus');
        const feedContainer = document.getElementById('feedContainer');
        const progressBar = document.getElementById('scanProgressBar');

        const formatMoney = (val) => val < 0.0001 ? `$${val.toFixed(7)}` : `$${val.toFixed(4)}`;
        const formatShort = (val) => new Intl.NumberFormat('en-US', { notation: "compact" }).format(val || 0);

        window.copyCA = function(address, btn) {
            navigator.clipboard.writeText(address).then(() => {
                const originalText = btn.innerText;
                btn.innerText = "COPIED ✓";
                btn.style.background = "var(--profit-green)";
                btn.style.color = "#fff";
                setTimeout(() => {
                    btn.innerText = originalText;
                    btn.style.background = "var(--saffron-accent)";
                    btn.style.color = "#000";
                }, 1500);
            });
        };

        function startProgressAnimation() {
            let width = 0;
            clearInterval(progressTimer);
            progressTimer = setInterval(() => {
                width += (100 / (SCAN_CYCLE_MS / 100));
                progressBar.style.width = `${Math.min(width, 100)}%`;
                if(width >= 100) width = 0;
            }, 100);
        }

        async function executeScan() {
            if (!isRunning) return;
            
            // Abort controller to prevent hung requests
            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 3000); // 3 second max timeout

            try {
                const response = await fetch(API_URL, { signal: controller.signal });
                clearTimeout(timeoutId);

                if (!response.ok) {
                    if (response.status === 429) throw new Error("Rate Limited by DexScreener");
                    throw new Error(`HTTP Error: ${response.status}`);
                }
                
                const data = await response.json();
                
                // Bulletproof check: Ensure data.pairs exists
                const pairs = data.pairs || []; 
                const now = Date.now();

                let winners = pairs.filter(p => 
                    p.chainId === 'solana' && 
                    p.pairCreatedAt && 
                    (now - p.pairCreatedAt) < (24 * 60 * 60 * 1000) &&
                    (p.liquidity?.usd || 0) >= MIN_LIQ &&
                    (p.volume?.h1 || 0) >= MIN_VOL &&
                    (p.priceChange?.h1 || 0) >= MIN_PUMP
                );

                winners.sort((a, b) => (b.volume?.h1 || 0) - (a.volume?.h1 || 0));
                
                const newHash = winners.map(p => p.baseToken.address).join('');
                if (newHash === currentHash) return; 
                currentHash = newHash;

                statusPulse.className = 'pulse-ring active'; // Reset to green on success

                if(winners.length === 0) {
                    feedContainer.innerHTML = `<div class="system-msg">Scanning... No coins currently meet the $10k Volume / 5% Pump criteria.</div>`;
                    topStatus.innerText = `Waiting for momentum...`;
                    return;
                }

                let html = "";
                winners.forEach(pair => {
                    const address = pair.baseToken.address;
                    const price = parseFloat(pair.priceUsd);
                    const tpPrice = price * 2; // +100%
                    
                    if (!knownTokens.has(address) && knownTokens.size > 0) {
                        new Audio('data:audio/wav;base64,UklGRl9vT19XQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YU').play().catch(()=>{});
                    }
                    knownTokens.add(address);

                    html += `
                        <div class="sniper-card">
                            <div class="card-top">
                                <div>
                                    <div class="coin-symbol">${pair.baseToken.symbol}</div>
                                    <div class="coin-name">Vol: $${formatShort(pair.volume?.h1)} • Liq: $${formatShort(pair.liquidity?.usd)}</div>
                                </div>
                                <div class="pump-badge">▲ ${pair.priceChange?.h1}%</div>
                            </div>
                            
                            <div class="data-grid">
                                <div class="data-box">
                                    <div class="data-label">Entry Price</div>
                                    <div class="data-value">${formatMoney(price)}</div>
                                </div>
                                <div class="data-box">
                                    <div class="data-label">Auto TP (2x)</div>
                                    <div class="data-value c-green">${formatMoney(tpPrice)}</div>
                                </div>
                            </div>

                            <div class="actions">
                                <button class="btn btn-snipe" onclick="copyCA('${address}', this)">COPY CA</button>
                                <a href="${pair.url}" target="_blank" class="btn btn-chart">Chart</a>
                            </div>
                        </div>
                    `;
                });

                feedContainer.innerHTML = html;
                topStatus.innerText = `Tracking ${winners.length} Active Runners`;
                
            } catch (err) {
                // Explicit Error Handling UI
                statusPulse.className = 'pulse-ring error';
                
                if (err.name === 'AbortError') {
                    topStatus.innerText = "Network Timeout. Retrying...";
                } else {
                    topStatus.innerText = "API Cooldown Mode";
                    console.error("Scanner Error:", err.message);
                }
            }
        }

        masterSwitch.addEventListener('click', () => {
            if (!isRunning) {
                isRunning = true;
                masterSwitch.innerText = "HALT SCANNER";
                masterSwitch.classList.add('active');
                
                executeScan(); 
                startProgressAnimation();
                scanTimer = setInterval(executeScan, SCAN_CYCLE_MS);
            } else {
                isRunning = false;
                masterSwitch.innerText = "INITIALIZE SCANNER";
                masterSwitch.classList.remove('active');
                statusPulse.className = 'pulse-ring';
                topStatus.innerText = "Status: Offline";
                
                clearInterval(scanTimer);
                clearInterval(progressTimer);
                progressBar.style.width = "0%";
                currentHash = ""; 
            }
        });
    </script>
</body>
</html>
