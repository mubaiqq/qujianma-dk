#!/usr/bin/env python3
from http.server import BaseHTTPRequestHandler, HTTPServer
import json
class H(BaseHTTPRequestHandler):
 def log_message(self,*a): pass
 def out(self,data,status=200):
  b=json.dumps(data,ensure_ascii=False).encode();self.send_response(status);self.send_header('Content-Type','application/json');self.send_header('Content-Length',str(len(b)));self.end_headers();self.wfile.write(b)
 def do_GET(self):
  if self.path.endswith('/models'): self.out({'data':[{'id':'mock-pickup-model'},{'id':'mock-fast'}]})
  else:self.out({'error':{'message':'not found'}},404)
 def do_POST(self):
  n=int(self.headers.get('Content-Length','0'));body=json.loads(self.rfile.read(n) or b'{}');text=json.dumps(body,ensure_ascii=False)
  if '银行验证码' in text:r={'is_pickup_message':False,'matched_station_id':None,'station_name':None,'station_address':None,'pickup_codes':[],'courier_name':None,'pickup_time':None,'confidence':.99}
  elif '测试短信' in text:r={'is_pickup_message':True,'matched_station_id':None,'station_name':'测试驿站','station_address':'','pickup_codes':['TEST-123'],'courier_name':'测试快递','pickup_time':'2026-07-23 22:00:00','confidence':.99}
  else:r={'is_pickup_message':True,'matched_station_id':None,'station_name':'圆通速递妈妈驿站','station_address':'火车站楼梯口下面客车进站口对面','pickup_codes':['AI-9-2468'],'courier_name':'申通快递','pickup_time':'2026-07-23 22:00:00','confidence':.98}
  self.out({'choices':[{'message':{'content':json.dumps(r,ensure_ascii=False)}}]})
HTTPServer(('127.0.0.1',18765),H).serve_forever()
