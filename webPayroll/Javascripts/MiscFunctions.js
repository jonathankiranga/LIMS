var tableToExcel = (function() {
  var uri = 'data:application/vnd.ms-excel;base64,'
    , template = '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40"><head><!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet><x:Name>{worksheet}</x:Name><x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions></x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]--></head><body><table>{table}</table></body></html>'
    , base64 = function(s) { return window.btoa(unescape(encodeURIComponent(s))) }
    , format = function(s, c) { return s.replace(/{(\w+)}/g, function(m, p) { return c[p]; }) }
  return function(table, name) {
    if (!table.nodeType) table = document.getElementById(table)
    var ctx = {worksheet: name || 'Worksheet', table: table.innerHTML}
    window.location.href = uri + base64(format(template, ctx))
  }
})()

///// this is javascript//////////////////////////////////////////////////////////////////////
function checkinput(input){
    if(input.value='')
        return false;
}


function defaultControl(c){
    c.select();
    c.focus();
}

function ReloadForm(fB){
    fB.click();
}

function rTN(e){
    const evt = e;
    if (!evt) return true;
    const k = evt.which ?? evt.keyCode;
    if (typeof k !== 'number') return true;
    const kC = String.fromCharCode(k);
    if (k === null || k === 0 || k === 8 || k === 9 || k === 13 || k === 27) return true;
    return "0123456789.,- ".indexOf(kC) > -1;
}
function rTI(e){
    const evt = e;
    if (!evt) return true;
    const k = evt.which ?? evt.keyCode;
    if (typeof k !== 'number') return true;
    const kC = String.fromCharCode(k);
    if (k === null || k === 0 || k === 8 || k === 9 || k === 13 || k === 27) return true;
    return "0123456789".indexOf(kC) > -1;
}
function rLocaleNumber(){
	var Lang = document.getElementById('Lang').value;
	switch(Lang){
		case 'US':
			var patt = /(?:^(-)?([1-9]{1}\d{0,2}(?:,?\d{3})*(?:\.\d{1,})?)$)|(?:^(-)?(0?\.\d{1,})$)|(?:^0$)/;
			break;
		case 'IN':
			var patt = /(?:^(-)?([1-9]{1}\d{0,1},)?(\d{2},)*(\d{3})(\.\d+)?$)|(?:^(-)?[1-9]{1}\d{0,2}(\.\d+)?$)|(?:^(-)?(0?\.\d{1,})$)|(?:^0$)/;
			break;
		case 'EE':
			var patt = /(?:^(-)?[1-9]{1}\d{0,2}(?:\s?\d{3})*(?:\.\d{1,})?$)|(?:^(-)?(0?\.\d{1,})$)|(?:^0$)/;
			break;
		case 'FR':
			var patt = /(?:^(-)?[1-9]{1}\d{0,2}(?:\s?\d{3})*(?:,\d{1,})?$)|(?:^(-)?(0?,\d{1,})$)|(?:^0$)/;
			break;
		case 'GM':
			var patt = /(?:^(-)?[1-9]{1}\d{0,2}(?:\.?\d{3})*(?:,\d{1,})?$)|(?:^(-)?(0?,\d{1,})$)|(?:^0$)/;
			break;
		default:
			alert('something is wrong with your language setting');


	}
	if(patt.test(this.value)){
		this.setCustomValidity('');
		return true;

	}else{
		this.setCustomValidity('The number format is wrong');
		return false;
	};
}
function assignComboToInput(c,i){
	i.value=c.value;
}
function inArray(v,tA,m){
	for (i=0;i<tA.length;i++) {
		if (v==tA[i].value) {
			return true;
		}
	}
	alert(m);
	return false;
}
function isDate(dS,dF){
	if (!dS || !String(dS).replace(/\\s/g,"")) return true;
	var parts=String(dS).trim().match(/^(\\d{1,4})[\\/.-](\\d{1,2})[\\/.-](\\d{1,4})$/);
	if (!parts){
		alert("Please enter the date in the format "+dF);
		return false;
	}
	var first=parseInt(parts[1],10), second=parseInt(parts[2],10), third=parseInt(parts[3],10);
	var day,month,year;
	if (dF==="d/m/Y" || dF==="d.m.Y") { day=first; month=second; year=third; }
	else if (dF==="Y/m/d" || dF==="Y-m-d") { year=first; month=second; day=third; }
	else { month=first; day=second; year=third; }
	var date=new Date(year,month-1,day);
	if (year<1000 || date.getFullYear()!==year || date.getMonth()!==month-1 || date.getDate()!==day){
		alert("Please enter a valid date in the format "+dF);
		return false;
	}
	return true;
}
function eitherOr(o,t){
	if (o.value!='') t.value='';
	else if (o.value=='NaN') o.value='';
}
/*Renier & Louis (info@tillcor.com) 25.02.2007
Copyright 2004-2007 Tillcor International
*/
days=new Array('Su','Mo','Tu','We','Th','Fr','Sa');
months=new Array('Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec');
dateDivID="calendar";
function Calendar(md,dF){
	iF=document.getElementsByName(md).item(0);
	pB=iF;
	x=pB.offsetLeft;
	y=pB.offsetTop+pB.offsetHeight;
	var p=pB;
	while (p.offsetParent){
		p=p.offsetParent;
		x+=p.offsetLeft;
		y+=p.offsetTop;
	}
	dt=convertDate(iF.value,dF);
	nN=document.createElement("div");
	nN.setAttribute("id",dateDivID);
	nN.setAttribute("style","visibility:hidden;");
	document.body.appendChild(nN);
	cD=document.getElementById(dateDivID);
	cD.style.position="absolute";
	cD.style.left=x+"px";
	cD.style.top=y+"px";
	cD.style.visibility=(cD.style.visibility=="visible" ? "hidden" : "visible");
	cD.style.display=(cD.style.display=="block" ? "none" : "block");
	cD.style.zIndex=10000;
	drawCalendar(md,dt.getFullYear(),dt.getMonth(),dt.getDate(),dF);
}
function drawCalendar(md,y,m,d,dF){
	var tD=new Date();
	if ((m>=0) && (y>0)) tD=new Date(y,m,1);
	else{
		d=tD.getDate();
		tD.setDate(1);
	}
	TR="<tr>";
	xTR="</tr>";
	TD="<td class='dpTD' onMouseOut='this.className=\"dpTD\";' onMouseOver='this.className=\"dpTDHover\";'";
	xTD="</td>";
	html="<table class='dpTbl'>"+TR+"<th colspan=\"3\">"+months[tD.getMonth()]+" "+tD.getFullYear()+"</th>"+"<td colspan=\"2\">"+
	getButtonCode(md,tD,-1,"&lt;",dF)+xTD+"<td colspan=\"2\">"+getButtonCode(md,tD,1,"&gt;",dF)+xTD+xTR+TR;
	for(i=0;i<days.length;i++) html+="<th>"+days[i]+"</th>";
		html+=xTR+TR;
	for (i=0;i<tD.getDay();i++) html+=TD+"&nbsp;"+xTD;
	do{
		dN=tD.getDate();
		TD_onclick=" onclick=\"postDate('"+md+"','"+formatDate(tD,dF)+"');\">";
		if (dN==d) html+="<td"+TD_onclick+"<div class='dpDayHighlight'>"+dN+"</div>"+xTD;
		else html+=TD+TD_onclick+dN+xTD;
		if (tD.getDay()==6) html+=xTR+TR;
		tD.setDate(tD.getDate()+1);
	} while (tD.getDate()>1)
	if (tD.getDay()>0) for (i=6;i>tD.getDay();i--) html+=TD+"&nbsp;"+xTD;
		html+="</table>";
	document.getElementById(dateDivID).innerHTML=html;
}
function getButtonCode(mD,dV,a,lb,dF){
	nM=(dV.getMonth()+a)%12;
	nY=dV.getFullYear()+parseInt((dV.getMonth()+a)/12,10);
if (nM<0){
	nM+=12;
	nY+=-1;
}
return "<button onClick='drawCalendar(\""+mD+"\","+nY+","+nM+","+1+",\""+dF+"\");'>"+lb+"</button>";
}
function formatDate(dV,dF){
	ds=String(dV.getDate());
	ms=String(dV.getMonth()+1);
	d=("0"+dV.getDate()).substring(ds.length-1,ds.length+1);
	m=("0"+(dV.getMonth()+1)).substring(ms.length-1,ms.length+1);
	y=dV.getFullYear();
	switch (dF) {
		case "d/m/Y":
			return d+"/"+m+"/"+y;
		case "d.m.Y":
			return d+"."+m+"."+y;
		case "Y/m/d":
			return y+"/"+m+"/"+d;
		case "Y-m-d":
			return y+"-"+m+"-"+d;
		default :
			return m+"/"+d+"/"+y;
	}
}
function convertDate(dS,dF){
	if (!dS || !String(dS).replace(/\\s/g,"")) return new Date();
	var parts=String(dS).trim().match(/^(\\d{1,4})[\\/.-](\\d{1,2})[\\/.-](\\d{1,4})$/);
	if (!parts) return new Date();
	var first=parseInt(parts[1],10), second=parseInt(parts[2],10), third=parseInt(parts[3],10);
	var day,month,year;
	if (dF==="d/m/Y" || dF==="d.m.Y") { day=first; month=second; year=third; }
	else if (dF==="Y/m/d" || dF==="Y-m-d") { year=first; month=second; day=third; }
	else { month=first; day=second; year=third; }
	var date=new Date(year,month-1,day);
	if (year<1000 || date.getFullYear()!==year || date.getMonth()!==month-1 || date.getDate()!==day) return new Date();
	return date;
}
function postDate(mydate,dS){
var iF=document.getElementsByName(mydate).item(0);
iF.value=dS;
var cD=document.getElementById(dateDivID);
cD.style.visibility="hidden";
cD.style.display="none";
iF.focus();
}
function clickDate(){
	Calendar(this.name,this.alt);
}
function changeDate(){
	isDate(this.value,this.alt);
}
function SortSelect() {
	selElem=this;
	var tmpArray = new Array();
	columnText=selElem.innerHTML;
	parentElem=selElem.parentNode;
	table=parentElem.parentNode;
	row = table.rows[0];
	for (var j = 0, col; col = row.cells[j]; j++) {
		if (row.cells[j].innerHTML==columnText) {
			columnNumber=j;
			if (selElem.className=="ascending") {
				selElem.className='descending';
				direction="a";
			} else {
				selElem.className='ascending';
				direction="d";
			}
		}
	}
	for (var i = 1, row; row = table.rows[i]; i++) {
		var rowArray = new Array();
		for (var j = 0, col; col = row.cells[j]; j++) {
			if (row.cells[j].tagName == 'TD' ) {
				rowArray[j]=row.cells[j].innerHTML;
				columnClass=row.cells[columnNumber].className;
			}
		}
		tmpArray[i]=rowArray;
	}
	tmpArray.sort(
		function(a,b) {
			if (direction=="a") {
				if (columnClass=="number") {
					return parseFloat(a[columnNumber])-parseFloat(b[columnNumber]);
				} else if (columnClass=="date") {
					da=new Date(a[columnNumber]);
					db=new Date(b[columnNumber]);
					return da>db;
				} else {
					return a[columnNumber].localeCompare(b[columnNumber])
				}
			} else {
				if (columnClass=="number") {
					return parseFloat(b[columnNumber])-parseFloat(a[columnNumber]);
				} else if (columnClass=="date") {
					da=new Date(a[columnNumber]);
					db=new Date(b[columnNumber]);
					return da<=db;
				} else {
					return b[columnNumber].localeCompare(a[columnNumber])
				}
			}
		}
	);
	for (var i = 0, row; row = table.rows[i+1]; i++) {
		var rowArray = new Array();
		rowArray=tmpArray[i];
		for (var j = 0, col; col = row.cells[j]; j++) {
			if (row.cells[j].tagName == 'TD' ) {
				row.cells[j].innerHTML=rowArray[j];
			}
		}
	}
	return;
}
function initial(){
	if (document.getElementsByTagName){
		var as=document.getElementsByTagName("a");
		for (var aIndex=0;aIndex<as.length;aIndex++){
			var a=as[aIndex];
			if (a.getAttribute("href") && a.getAttribute("rel")=="external") a.target="_blank";
		}
	}
	var ds=document.getElementsByTagName("input");
	for (var i=0;i<ds.length;i++){
		var input=ds[i];
		var classes=(input.className || "").split(/\\s+/);
		if (classes.indexOf("date") !== -1){
			// Use the application's DefaultDateFormat supplied in the alt attribute.
			input.onclick=clickDate;
			input.onchange=changeDate;
		}
		if(input.getAttribute("data-type") == 'no-illegal-chars') input.pattern="(?!^ +$)[^?'\\u0022+.&\\\\><]*";
		if (input.className=="number") input.onkeypress=rTN;
		if (input.className=="integer") input.onkeypress=rTI;
		if (input.className=="number"){
			input.origonchange=input.onchange;
			input.newonchange=rLocaleNumber;
			input.onchange=function(){
				if(this.origonchange) this.origonchange();
				this.newonchange();
			};
		}
	}
	var headers=document.getElementsByTagName("th");
	for (var j=0;j<headers.length;j++){
		if (headers[j].className=="ascending") headers[j].onclick=SortSelect;
	}
}


window.onload=initial;
