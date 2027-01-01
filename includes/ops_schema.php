<?php
// Label, allowed states, fields, optional parent register.
// A leading ? marks an optional field. The first field is the record heading.
function opsSchema(): array
{
    $person = ['name'=>'Full name','email'=>'Email|email','phone'=>'?Phone','skills'=>'Skills and availability|textarea'];
    $signup = ['Pending','Active','Inactive','Declined'];
    return [
        'jobs'=>['Vacancies',['Draft','Open','Closed'],[
            'title'=>'Job title','team'=>'Department','location'=>'Location or remote','contract'=>'Contract type',
            'salary'=>'Salary range and currency','end'=>'Application deadline|date',
            'description'=>'Responsibilities and application instructions|textarea','criteria'=>'Job requirements (one per line)|textarea']],
        'applications'=>['Candidates',['Applied','Shortlisted','Interview','Offered','Hired','Declined','Withdrawn'],[
            'name'=>'Full name','email'=>'Email|email','phone'=>'?Phone','cv'=>'CV as text • qualifications, relevant work and skills|textarea',
            'motivation'=>'How do you meet the requirements?|textarea','interview'=>'?Interview date and time (Dhaka)|datetime-local',
            'feedback'=>'?Interview evidence and assessment|textarea','offer'=>'?Offer terms and reference|textarea',
            'accepted'=>'?Signed acceptance reference','start'=>'?Employment start|date'],'jobs'],
        'employees'=>['Employees',['Onboarding','Active','On leave','Exited'],[
            'name'=>'Full name','email'=>'Email|email','phone'=>'?Phone','role'=>'Job title','team'=>'Department',
            'account'=>'?Verified employee account ID (grants private portal access)|number','manager'=>'?Supervisor','location'=>'Location','start'=>'Start date|date','contract'=>'Contract type or reference',
            'end'=>'?Contract expiry|date','salary'=>'?Monthly base pay (BDT)|money',
            'onboarding'=>'?Orientation, safeguarding and policy acknowledgments|textarea',
            'exit_date'=>'?Last working day|date','exit_notes'=>'?Handover, assets and access removal|textarea']],
        'attendance'=>['Attendance',['Present','Remote','Absent','Holiday'],[
            'day'=>'Work date|date','hours'=>'Hours worked|hours','notes'=>'?Shift notes'],'employees'],
        'leave'=>['Leave',['Requested','Approved','Denied','Cancelled'],[
            'type'=>'Leave type','start'=>'First day|date','end'=>'Last day|date','notes'=>'?Coverage plan'],'employees'],
        'pay'=>['Payroll',['Draft','Approved','Paid'],[
            'period'=>'Pay month|month','base'=>'Base pay (BDT)|money','extras'=>'Allowances (BDT)|money',
            'deductions'=>'Deductions (BDT)|money','payment'=>'?Unique payment or voucher reference',
            'paid_on'=>'?Date paid|date','method'=>'?Payment method|,bank_transfer,cash,bikash,paypal,stripe,other'],'employees'],
        'reviews'=>['Staff development',['Planned','Completed'],[
            'title'=>'Training or performance review','day'=>'Review date|date','goals'=>'Objectives|textarea',
            'notes'=>'?Results and next steps|textarea','next'=>'?Follow-up|date'],'employees'],
        'volunteers'=>['Volunteers',$signup,$person+['assignment'=>'?Assignment and supervisor','checks'=>'?Induction and safeguarding checks']],
        'service'=>['Volunteer service',['Logged','Verified'],[
            'title'=>'Activity','day'=>'Service date|date','hours'=>'Hours|hours','supervisor'=>'Supervisor'],'volunteers'],
        'members'=>['Membership',$signup,$person+['start'=>'?Joined|date','end'=>'?Renewal due|date','dues'=>'?Annual dues (BDT)|money','receipt'=>'?Receipt reference']],
        'meetings'=>['Board meetings',['Planned','Held','Approved','Cancelled'],[
            'title'=>'Meeting title','when'=>'Meeting time (Dhaka)|datetime-local','venue'=>'Venue or call details',
            'agenda'=>'Agenda|textarea','attendance'=>'?Attendees, quorum and conflicts|textarea',
            'minutes'=>'?Minutes and votes|textarea','chair'=>'Chairperson']],
        'resolutions'=>['Resolutions',['Proposed','Adopted','Rejected','Implemented'],[
            'title'=>'Resolution','text'=>'Decision and voting record|textarea','owner'=>'Responsible person','end'=>'Due date|date',
            'result'=>'?Implementation evidence|textarea'],'meetings'],
        'budgets'=>['Budgets',['Draft','Approved','Closed'],[
            'category'=>'Expense category as entered in Accounting','year'=>'Budget year|year','amount'=>'Approved limit (BDT)|money','notes'=>'?Budget rationale|textarea']],
        'bank'=>['Bank reconciliation',['Unmatched','Matched'],[
            'reference'=>'Statement line reference (unique)','day'=>'Bank date|date','amount'=>'Signed movement (BDT, negative for debit)|signed',
            'ledger'=>'?Posted ledger ID|number','event'=>'Movement|Posting,Reversal','notes'=>'?Difference or investigation notes']],
        'partners'=>['Partners and MoUs',['Prospect','Due diligence','Signed','Expired','Terminated'],[
            'name'=>'Organization','country'=>'Country','contact'=>'Contact|email','checks'=>'?Due diligence and risk assessment|textarea',
            'agreement'=>'?MoU reference and obligations|textarea','start'=>'?Effective date|date','end'=>'?Expiry or renewal|date']],
        'grants'=>['Grants',['Preparing','Submitted','Awarded','Reporting','Closed','Declined'],[
            'title'=>'Grant title','donor'=>'Funder','end'=>'Application deadline|date','amount'=>'Requested amount|money',
            'currency'=>'Currency (ISO code)','award'=>'?Awarded amount|money','restrictions'=>'?Restrictions and approvals|textarea',
            'next'=>'?Reporting deadline|date','report'=>'?Report reference or outcome|textarea']],
    ];
}
const OPS_HR = ['jobs','applications','employees','attendance','leave','pay','reviews'];
const OPS_PUBLIC = ['applications','volunteers','members'];
const OPS_GROUPS = [
    'Recruitment'=>['jobs','applications'],
    'Employees'=>['employees','attendance','leave','pay','reviews'],
    'Community'=>['volunteers','service','members'],
    'Governance'=>['meetings','resolutions'],
    'Finance'=>['budgets','bank','ledger','annual'],
    'Partnerships'=>['partners','grants'],
    'Controls'=>['security','audit']
];
function opsSpec(string $spec): array
{
    [$label,$type] = array_pad(explode('|',ltrim($spec,'?')),2,'text');
    return [$label,$type==='textarea'?8000:180,$spec[0]!=='?',$type];
}
