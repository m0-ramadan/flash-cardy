'use client';
import { useEffect, useState } from 'react';

export default function EzyAiSettingsPage() {
  const [status, setStatus] = useState<any>({ connected: false, loading: true });
  const [enabled, setEnabled] = useState(true);
  const [model, setModel] = useState('ai-pro');

  useEffect(() => {
    fetch('/api/ezyai/settings').then((r) => r.json()).then((d) => setStatus({ ...d, loading: false })).catch(() => setStatus({ connected: false, degraded: true, loading: false }));
  }, []);

  return (
    <main className="p-6 max-w-3xl mx-auto space-y-4">
      <h1 className="text-2xl font-bold">EzyCode AI Settings</h1>
      <div className="p-4 border rounded space-y-2">
        <div>Status: <strong id="ezyai-conn">{status.connected ? 'Connected' : 'Degraded / Configure AI_API_KEY in .env'}</strong></div>
        <div>Model: <select id="ezyai-model" value={model} onChange={(e) => setModel(e.target.value)} className="border px-2 py-1 rounded"><option value="ai-pro">ai-pro</option></select></div>
        <label className="flex items-center gap-2"><input id="ezyai-toggle" type="checkbox" checked={enabled} onChange={(e) => setEnabled(e.target.checked)} /> Enable AI Features</label>
      </div>
    </main>
  );
}
