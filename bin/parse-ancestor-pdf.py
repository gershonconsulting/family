"""Extract proposed people and parent links from vector MyHeritage ancestor PDFs.

Usage: python bin/parse-ancestor-pdf.py input.pdf output.json
Never treats the extraction as verified genealogy; retains each literal cell and bbox.
"""
import sys, json, re
from pathlib import Path
import pdfplumber
from pdfplumber.utils import extract_text

def parse(path):
    pdf=pdfplumber.open(path)
    result=[]
    for page in pdf.pages:
        bold=[c for c in page.chars if 'Bold' in c['fontname'] and 8.8<c['size']<9.2]
        if not bold: raise ValueError('Unsupported ancestor layout: no expected name font')
        ys=sorted(set(round(c['top'],2) for c in bold))
        row_starts=[]
        for y in ys:
            if not row_starts or y-row_starts[-1]>150: row_starts.append(y)
        vertical=[l for l in page.lines if abs(l['x1']-l['x0'])<.1 and l['height']>1]
        horizontal=[l for l in page.lines if abs(l['top']-l['bottom'])<.1 and l['width']>1]
        people=[]
        for row,y in enumerate(row_starts):
            first=sorted([c for c in bold if abs(c['top']-y)<.2],key=lambda c:c['x0'])
            groups=[]
            for c in first:
                if not groups or c['x0']-groups[-1][-1]['x1']>20: groups.append([])
                groups[-1].append(c)
            for group in groups:
                approx=(group[0]['x0']+group[-1]['x1'])/2
                local_lines=[l for l in vertical if y-180<l['bottom']<y-25 or y<l['top']<y+175]
                nearest=min((l['x0'] for l in local_lines or vertical),key=lambda x:abs(x-approx))
                center=nearest if abs(nearest-approx)<20 else approx
                bbox=(max(0,center-66),y-.5,min(page.width,center+66),min(page.height,y+175))
                chars=[c for c in page.chars if bbox[0]<=((c['x0']+c['x1'])/2)<=bbox[2] and bbox[1]<=c['top']<bbox[3]]
                names=[c for c in chars if 'Bold' in c['fontname'] and 8.8<c['size']<9.2]
                name=' '.join(extract_text(names,x_tolerance=1).split())
                literal=extract_text(chars,x_tolerance=1)
                people.append({'key':f'p{page.page_number}-r{row}-x{round(center)}','name':name,'x':center,'y':y,'page':page.page_number,'bbox':bbox,'literal':literal,'row':row})
        links=[]
        for child in people:
            stems=[l for l in vertical if abs(l['x0']-child['x'])<2 and child['y']-180<l['bottom']<child['y']-25]
            if not stems: continue
            stem=max(stems,key=lambda l:l['bottom']); union=stem['top']; left=right=child['x']
            for _ in range(5):
                for l in horizontal:
                    if abs(l['top']-union)<1 and l['x0']<=right+1 and l['x1']>=left-1:
                        left=min(left,l['x0']);right=max(right,l['x1'])
            parent_lines=[l for l in vertical if abs(l['bottom']-union)<1 and l['top']<union-2 and left-1<=l['x0']<=right+1]
            for line in parent_lines:
                matches=[p for p in people if abs(p['x']-line['x0'])<2 and p['y']<line['top'] and p['row']==child['row']-1]
                if matches:
                    parent=max(matches,key=lambda p:p['y'])
                    links.append({'parent':parent['key'],'child':child['key'],'page':page.page_number})
        keys={p['key'] for p in people}
        if len(keys)!=len(people) or len(links)!=len(people)-1:
            raise ValueError('Ancestor layout did not form one complete tree; review the original before importing')
        counts={k:sum(e['child']==k for e in links) for k in keys}
        if any(n>2 for n in counts.values()):
            raise ValueError('Ambiguous parent connectors require manual review')
        result.append({'page':page.page_number,'people':people,'parents':links})
    return result

if __name__=='__main__':
    parsed=parse(sys.argv[1]); Path(sys.argv[2]).write_text(json.dumps(parsed,ensure_ascii=False,indent=2),encoding='utf-8')
    print(json.dumps({'people':sum(len(p['people']) for p in parsed),'parent_links':sum(len(p['parents']) for p in parsed)}))
