import {createReadHandler} from './handler.mjs';
const keys=JSON.parse(Deno.env.get('SUPABASE_SECRET_KEYS')||'{}');
const key=keys.default||Deno.env.get('SUPABASE_SERVICE_ROLE_KEY');
if(!key)throw new Error('Internal database credential unavailable');
Deno.serve(createReadHandler(Deno.env.get('SUPABASE_URL')!,key));
