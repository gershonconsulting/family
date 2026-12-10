CREATE SCHEMA IF NOT EXISTS family_private;
REVOKE ALL ON SCHEMA family_private FROM PUBLIC,anon;
GRANT USAGE ON SCHEMA family_private TO authenticated;
CREATE TABLE public.family_memberships (
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
 tree_id uuid NOT NULL, person_id uuid NOT NULL,
 email text NOT NULL CHECK (email=lower(btrim(email)) AND length(email)<=254 AND email LIKE '%@%'),
 user_id uuid REFERENCES auth.users(id),
 role text NOT NULL DEFAULT 'member' CHECK (role IN ('admin','member')),
 status text NOT NULL DEFAULT 'eligible' CHECK (status IN ('eligible','pending','approved','denied','revoked')),
 requested_at timestamptz, decided_at timestamptz, decided_by uuid REFERENCES auth.users(id),
 created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(tree_id,email), UNIQUE(tree_id,person_id),
 FOREIGN KEY(tree_id,person_id) REFERENCES public.tree_people(tree_id,person_id)
);
ALTER TABLE public.family_memberships ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.family_memberships FROM PUBLIC,anon,authenticated;
GRANT SELECT ON public.family_memberships TO authenticated;
CREATE TABLE public.family_membership_audit (
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(), actor_id uuid NOT NULL REFERENCES auth.users(id),
 membership_id uuid NOT NULL REFERENCES public.family_memberships(id), action text NOT NULL,
 created_at timestamptz NOT NULL DEFAULT now()
);
ALTER TABLE public.family_membership_audit ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.family_membership_audit FROM PUBLIC,anon,authenticated;

-- Canonical, currently verified identity. No user_metadata authorization.
CREATE FUNCTION family_private.verified_email() RETURNS text LANGUAGE sql STABLE
SECURITY DEFINER SET search_path='' AS $$
 SELECT lower(u.email) FROM auth.users u WHERE u.id=(SELECT auth.uid()) AND u.email_confirmed_at IS NOT NULL
$$;
CREATE FUNCTION family_private.can_read(p_tree uuid) RETURNS boolean LANGUAGE sql STABLE
SECURITY DEFINER SET search_path='' AS $$
 SELECT (SELECT auth.uid()) IS NOT NULL AND EXISTS(
 SELECT 1 FROM public.family_memberships m WHERE m.tree_id=p_tree AND m.email=family_private.verified_email()
 AND m.status='approved' AND (m.user_id IS NULL OR m.user_id=(SELECT auth.uid())))
$$;
CREATE FUNCTION family_private.is_admin(p_tree uuid) RETURNS boolean LANGUAGE sql STABLE
SECURITY DEFINER SET search_path='' AS $$
 SELECT (SELECT auth.uid()) IS NOT NULL AND EXISTS(
 SELECT 1 FROM public.family_memberships m WHERE m.tree_id=p_tree AND m.email=family_private.verified_email()
 AND m.status='approved' AND m.role='admin' AND (m.user_id IS NULL OR m.user_id=(SELECT auth.uid())))
$$;
REVOKE ALL ON FUNCTION family_private.verified_email(),family_private.can_read(uuid),family_private.is_admin(uuid) FROM PUBLIC,anon;
GRANT EXECUTE ON FUNCTION family_private.verified_email(),family_private.can_read(uuid),family_private.is_admin(uuid) TO authenticated;
CREATE POLICY family_membership_self_or_admin ON public.family_memberships FOR SELECT TO authenticated
 USING (email=family_private.verified_email() OR family_private.is_admin(tree_id));

CREATE FUNCTION public.family_account() RETURNS SETOF public.family_memberships LANGUAGE sql STABLE
SECURITY INVOKER SET search_path='' AS $$
 SELECT * FROM public.family_memberships WHERE email=family_private.verified_email()
$$;
REVOKE ALL ON FUNCTION public.family_account() FROM PUBLIC,anon;
GRANT EXECUTE ON FUNCTION public.family_account() TO authenticated;

CREATE FUNCTION family_private.request_access() RETURNS jsonb LANGUAGE plpgsql
SECURITY DEFINER SET search_path='' AS $$
DECLARE member public.family_memberships; caller uuid:=(SELECT auth.uid()); address text:=family_private.verified_email();
BEGIN
 IF caller IS NULL OR address IS NULL THEN RAISE EXCEPTION 'Verified sign-in required' USING ERRCODE='42501'; END IF;
 SELECT * INTO member FROM public.family_memberships WHERE email=address FOR UPDATE;
 IF NOT FOUND OR member.status NOT IN ('eligible','pending','approved') OR (member.user_id IS NOT NULL AND member.user_id<>caller)
 THEN RAISE EXCEPTION 'Ask the administrator to link and approve your family email' USING ERRCODE='42501'; END IF;
 IF member.status='eligible' THEN
  UPDATE public.family_memberships SET user_id=caller,status='pending',requested_at=now() WHERE id=member.id;
  INSERT INTO public.family_membership_audit(actor_id,membership_id,action) VALUES(caller,member.id,'request');
 END IF;
 RETURN jsonb_build_object('status',CASE WHEN member.status='approved' THEN 'approved' ELSE 'pending' END);
END $$;
CREATE FUNCTION public.family_request_access() RETURNS jsonb LANGUAGE sql SECURITY INVOKER SET search_path='' AS $$SELECT family_private.request_access()$$;
REVOKE ALL ON FUNCTION family_private.request_access(),public.family_request_access() FROM PUBLIC,anon;
GRANT EXECUTE ON FUNCTION family_private.request_access(),public.family_request_access() TO authenticated;

CREATE FUNCTION family_private.manage_access(p_action text,p_email text DEFAULT NULL,p_person uuid DEFAULT NULL,p_id uuid DEFAULT NULL)
RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER SET search_path='' AS $$
DECLARE collection uuid; target public.family_memberships; caller uuid:=(SELECT auth.uid()); address text:=lower(btrim(p_email));
BEGIN
 IF caller IS NULL OR family_private.verified_email() IS NULL THEN RAISE EXCEPTION 'Verified sign-in required' USING ERRCODE='42501'; END IF;
 SELECT tree_id INTO collection FROM public.family_memberships WHERE email=family_private.verified_email() AND role='admin' AND status='approved';
 IF collection IS NULL OR NOT family_private.is_admin(collection) THEN RAISE EXCEPTION 'Administrator access required' USING ERRCODE='42501'; END IF;
 IF p_action='link' THEN
  IF address IS NULL OR address NOT LIKE '%@%' OR length(address)>254 OR p_person IS NULL THEN RAISE EXCEPTION 'Person and valid email required'; END IF;
  INSERT INTO public.family_memberships(tree_id,person_id,email) VALUES(collection,p_person,address) RETURNING * INTO target;
 ELSIF p_action IN ('approve','deny','revoke') THEN
  SELECT * INTO target FROM public.family_memberships WHERE id=p_id AND tree_id=collection FOR UPDATE;
  IF NOT FOUND OR target.role='admin' THEN RAISE EXCEPTION 'This membership cannot be changed'; END IF;
  IF p_action='approve' AND (target.status<>'pending' OR target.user_id IS NULL OR NOT EXISTS(SELECT 1 FROM auth.users u WHERE u.id=target.user_id AND lower(u.email)=target.email AND u.email_confirmed_at IS NOT NULL))
  THEN RAISE EXCEPTION 'The person must verify their registered email and request approval first'; END IF;
  UPDATE public.family_memberships SET status=CASE p_action WHEN 'approve' THEN 'approved' WHEN 'deny' THEN 'denied' ELSE 'revoked' END,decided_at=now(),decided_by=caller WHERE id=target.id;
 ELSIF p_action<>'list' THEN RAISE EXCEPTION 'Unknown administration action'; END IF;
 IF p_action<>'list' THEN INSERT INTO public.family_membership_audit(actor_id,membership_id,action) VALUES(caller,target.id,p_action); END IF;
 RETURN COALESCE((SELECT jsonb_agg(to_jsonb(m) ORDER BY m.created_at) FROM public.family_memberships m WHERE tree_id=collection),'[]'::jsonb);
END $$;
CREATE FUNCTION public.family_manage_access(p_action text,p_email text DEFAULT NULL,p_person uuid DEFAULT NULL,p_id uuid DEFAULT NULL)
RETURNS jsonb LANGUAGE sql SECURITY INVOKER SET search_path='' AS $$SELECT family_private.manage_access(p_action,p_email,p_person,p_id)$$;
REVOKE ALL ON FUNCTION family_private.manage_access(text,text,uuid,uuid),public.family_manage_access(text,text,uuid,uuid) FROM PUBLIC,anon;
GRANT EXECUTE ON FUNCTION family_private.manage_access(text,text,uuid,uuid),public.family_manage_access(text,text,uuid,uuid) TO authenticated;

-- Approved membership governs reads even when a client bypasses the web UI.
GRANT SELECT ON public.trees,public.tree_people,public.people,public.claims,public.sources,public.contributors TO authenticated;
CREATE POLICY family_approved_trees ON public.trees FOR SELECT TO authenticated USING (family_private.can_read(id));
CREATE POLICY family_approved_tree_people ON public.tree_people FOR SELECT TO authenticated USING (family_private.can_read(tree_id));
CREATE POLICY family_approved_people ON public.people FOR SELECT TO authenticated USING (EXISTS(SELECT 1 FROM public.tree_people tp WHERE tp.person_id=people.id AND family_private.can_read(tp.tree_id)));
CREATE POLICY family_approved_claims ON public.claims FOR SELECT TO authenticated USING (family_private.can_read(tree_id));
CREATE POLICY family_approved_sources ON public.sources FOR SELECT TO authenticated USING (family_private.can_read(tree_id));
-- Contributor contact information remains inaccessible to family users.
REVOKE SELECT ON public.contributors FROM authenticated;
GRANT SELECT(id,display_name) ON public.contributors TO authenticated;
CREATE POLICY family_approved_contributors ON public.contributors FOR SELECT TO authenticated USING (EXISTS(SELECT 1 FROM public.sources s WHERE s.contributor_id=contributors.id AND family_private.can_read(s.tree_id)) OR EXISTS(SELECT 1 FROM public.claims c WHERE c.entered_by_contributor_id=contributors.id AND family_private.can_read(c.tree_id)));

CREATE FUNCTION public.family_user_snapshot() RETURNS jsonb LANGUAGE plpgsql STABLE SECURITY INVOKER SET search_path='' AS $$
DECLARE collection uuid;
BEGIN
 SELECT tree_id INTO collection FROM public.family_memberships WHERE email=family_private.verified_email() AND status='approved' AND family_private.can_read(tree_id);
 IF collection IS NULL THEN RAISE EXCEPTION 'Approved family access required' USING ERRCODE='42501'; END IF;
 RETURN jsonb_build_object(
 'tree',(SELECT to_jsonb(t) FROM public.trees t WHERE t.id=collection),
 'people',COALESCE((SELECT jsonb_agg(p) FROM public.people p JOIN public.tree_people tp ON tp.person_id=p.id WHERE tp.tree_id=collection),'[]'::jsonb),
 'claims',COALESCE((SELECT jsonb_agg(c ORDER BY c.created_at,c.id) FROM (SELECT * FROM public.claims WHERE tree_id=collection ORDER BY created_at,id LIMIT 10000) c),'[]'::jsonb),
 'sources',COALESCE((SELECT jsonb_agg(s ORDER BY s.created_at,s.id) FROM public.sources s WHERE s.tree_id=collection),'[]'::jsonb),
 'contributors',COALESCE((SELECT jsonb_agg(jsonb_build_object('id',c.id,'display_name',c.display_name)) FROM public.contributors c),'[]'::jsonb));
END $$;
REVOKE ALL ON FUNCTION public.family_user_snapshot() FROM PUBLIC,anon;
GRANT EXECUTE ON FUNCTION public.family_user_snapshot() TO authenticated;
