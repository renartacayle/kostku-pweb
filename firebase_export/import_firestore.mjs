import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { initializeApp, cert } from 'firebase-admin/app';
import { getFirestore } from 'firebase-admin/firestore';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const keyPath = process.env.GOOGLE_APPLICATION_CREDENTIALS || path.join(__dirname, 'serviceAccountKey.json');
const dataPath = path.join(__dirname, 'kostku_firestore.json');

if (!fs.existsSync(keyPath)) {
  console.error(`Service account key tidak ditemukan di: ${keyPath}`);
  console.error('Unduh dari Firebase Console -> Project Settings -> Service Accounts -> Generate new private key.');
  process.exit(1);
}

const serviceAccount = JSON.parse(fs.readFileSync(keyPath, 'utf8'));
initializeApp({ credential: cert(serviceAccount) });

const db = getFirestore();
const bundle = JSON.parse(fs.readFileSync(dataPath, 'utf8'));

for (const [collectionName, docs] of Object.entries(bundle)) {
  const entries = Object.entries(docs || {});
  if (entries.length === 0) {
    console.log(`[skip] ${collectionName}: 0 dokumen`);
    continue;
  }

  let batch = db.batch();
  let count = 0;
  for (const [docId, fields] of entries) {
    const ref = db.collection(collectionName).doc(String(docId));
    batch.set(ref, fields, { merge: true });
    count++;
    if (count % 400 === 0) {
      await batch.commit();
      batch = db.batch();
    }
  }
  if (count % 400 !== 0) {
    await batch.commit();
  }
  console.log(`[ok] ${collectionName}: ${count} dokumen diimpor`);
}

console.log('Selesai mengimpor seluruh koleksi ke Firestore.');
