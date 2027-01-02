import path from 'path';
import dotenv from 'dotenv';
import { restoreSite } from './utils/site-state';

dotenv.config({ path: path.resolve(__dirname, '.env'), quiet: true });

export default function globalTeardown(): void {
  restoreSite();
}
