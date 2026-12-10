-- An independent read-only grant. No write functions consume this credential.
CREATE TABLE IF NOT EXISTS public.family_read_tokens (
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
 token_hash text NOT NULL UNIQUE CHECK (token_hash ~ '^[a-f0-9]{64}$'),
 tree_id uuid NOT NULL REFERENCES public.trees(id),
 expires_at timestamptz NOT NULL,
 revoked_at timestamptz,
 created_at timestamptz NOT NULL DEFAULT now(),
 CHECK (expires_at > created_at AND expires_at <= created_at + interval '30 days')
);
ALTER TABLE public.family_read_tokens ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.family_read_tokens FROM PUBLIC, anon, authenticated;
GRANT SELECT ON public.family_read_tokens TO service_role;

-- One transaction returns one consistent collection after token validation.
-- SECURITY INVOKER: only the Edge Function's internal service role may execute.
CREATE OR REPLACE FUNCTION public.family_read_snapshot(p_token_hash text)
RETURNS jsonb LANGUAGE plpgsql STABLE SECURITY INVOKER
SET search_path = '' AS $$
DECLARE collection uuid; snapshot jsonb;
BEGIN
 SELECT tree_id INTO collection FROM public.family_read_tokens
 WHERE token_hash=p_token_hash AND revoked_at IS NULL AND expires_at>now();
 IF NOT FOUND THEN RAISE EXCEPTION 'Unauthorized' USING ERRCODE='28000'; END IF;
 SELECT jsonb_build_object(
 'tree',(SELECT to_jsonb(t) FROM public.trees t WHERE t.id=collection),
 'people',COALESCE((SELECT jsonb_agg(p) FROM public.people p JOIN public.tree_people tp ON tp.person_id=p.id WHERE tp.tree_id=collection),'[]'::jsonb),
 'claims',COALESCE((SELECT jsonb_agg(c ORDER BY c.created_at,c.id) FROM (SELECT * FROM public.claims WHERE tree_id=collection ORDER BY created_at,id LIMIT 10000) c),'[]'::jsonb),
 'sources',COALESCE((SELECT jsonb_agg(s ORDER BY s.created_at,s.id) FROM public.sources s WHERE s.tree_id=collection),'[]'::jsonb),
 'contributors',COALESCE((SELECT jsonb_agg(jsonb_build_object('id',c.id,'display_name',c.display_name)) FROM public.contributors c WHERE c.id IN (SELECT contributor_id FROM public.sources WHERE tree_id=collection) OR c.id IN (SELECT entered_by_contributor_id FROM public.claims WHERE tree_id=collection)),'[]'::jsonb)
 ) INTO snapshot;
 RETURN snapshot;
END $$;
REVOKE ALL ON FUNCTION public.family_read_snapshot(text) FROM PUBLIC,anon,authenticated;
GRANT EXECUTE ON FUNCTION public.family_read_snapshot(text) TO service_role;
GRANT SELECT ON public.trees,public.people,public.tree_people,public.claims,public.sources,public.contributors TO service_role;
