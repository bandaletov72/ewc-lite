# Run against a disposable loopback EWC fixture only; this test creates and revokes grants.
import base64, hashlib, re, secrets
from http.cookiejar import CookieJar
import os
from urllib.parse import urlencode,parse_qs,urlsplit
from urllib.request import build_opener,HTTPCookieProcessor,HTTPRedirectHandler,Request
from urllib.error import HTTPError
import json
class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self,*args): return None
client=build_opener(HTTPCookieProcessor(CookieJar()),NoRedirect())
base = "http://127.0.0.1:" + str(int(os.environ.get("EWC_TEST_PORT", "28849")))
def send(path,body=None,token=None,method=None):
    if isinstance(body,dict): body=urlencode(body).encode()
    q=Request(base+path,data=body,headers=({'Authorization':'Bearer '+token} if token else {}),method=method)
    try: r=client.open(q,timeout=10)
    except HTTPError as e: r=e
    return r.status,r.headers,r.read().decode(errors='replace')
def status(resp,expected):
    assert resp[0]==expected,(resp[0],expected,resp[2][:600])
    return resp
def csrf(html):
    return re.search(r'name="csrf" value="([^"]+)',html)[1]
callback=os.environ.get('EWC_TEST_CALLBACK', 'https://connector.example.com/connect/callback')
def flow(write=False,login=False):
    state=secrets.token_hex(32); verifier=secrets.token_hex(32)
    challenge=base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).decode().rstrip('=')
    params={'chatgpt-connect':'1','response_type':'code','client_id':'ewc-lite-cms-admin','redirect_uri':callback,'state':state,'code_challenge':challenge,'code_challenge_method':'S256'}
    status(send('/admin/?'+urlencode({**params,'redirect_uri':'https://other.example/connect/callback'})),400)
    page=status(send('/admin/?'+urlencode(params)),200)[2]
    if login:
        assert 'fixtureadmin' not in page
        loc=status(send('/admin/',{'action':'login','csrf':csrf(page),'username':'fixtureadmin','password':'local-fixture-9415'}),303)[1]['location']
        assert loc=='/admin/?chatgpt-connect=1',loc
        page=status(send(loc),200)[2]
    assert urlsplit(callback).hostname in page
    status(send('/admin/?chatgpt-connect=1',{'csrf':'fake','chatgpt_action':'approve'}),403)
    body={'csrf':csrf(page),'chatgpt_action':'approve'}
    if write: body['access']='write'
    dest=status(send('/admin/?chatgpt-connect=1',body),303)[1]['location']
    assert dest.startswith(callback+'?')
    fields=parse_qs(urlsplit(dest).query)
    assert fields['state']==[state] and 'access_token' not in fields
    claim={'grant_type':'authorization_code','client_id':'ewc-lite-cms-admin','redirect_uri':callback,'code':fields['code'][0],'code_verifier':verifier}
    status(send('/admin/chatgpt-token.php',{**claim,'code_verifier':'z'*64}),400)
    result=json.loads(status(send('/admin/chatgpt-token.php',claim),200)[2])
    assert result['token_type']=='Bearer' and result['expires_in']==86400
    status(send('/admin/chatgpt-token.php',claim),400)
    return result['access_token'],csrf(page)
read,csrf0=flow(login=True)
status(send('/api/v1/pages?per_page=1',token=read),200)
status(send('/api/v1/pages?per_page=1',token='ewc_'+'e'*64),200)
status(send('/api/v1/pages/index.php',token=read,method='PATCH'),403)
write,csrf1=flow(write=True)
page=json.loads(status(send('/api/v1/pages/page?path=index.php',token=write),200)[2])
assert page['revision']
original=page.get('fields',{}).get('title',page.get('title',''))
def preview(token,revision):
    body=json.dumps({'path':'index.php','revision':revision,'changes':{'title':'EWC test only'}}).encode()
    q=Request(base+"/api/v1/pages/preview",data=body,headers={'Authorization':'Bearer '+token,'Content-Type':'application/json'})
    try: r=client.open(q,timeout=10)
    except HTTPError as e: r=e
    return r.status,r.headers,r.read().decode()
proposal=json.loads(status(preview(write,page['revision']),200)[2])
assert proposal['diff']['title']['after']=='EWC test only'
assert json.loads(status(send('/api/v1/pages/page?path=index.php',token=write),200)[2])['revision']==page['revision']
status(preview(write,'0'*64),412)
status(send('/admin/?chatgpt-connect=1',{'csrf':csrf1,'chatgpt_action':'revoke'}),303)
status(send('/api/v1/pages?per_page=1',token=read),401)
status(send('/api/v1/pages?per_page=1',token=write),401)
status(send('/api/v1/pages?per_page=1',token='ewc_'+'e'*64),200)
print('EWC HTTPS-style loopback fixture: login and consent, redirect binding, CSRF, S256, one-time code, read, preview-only, stale revision, raw PATCH denial, revoke, and legacy key compatibility passed.')
