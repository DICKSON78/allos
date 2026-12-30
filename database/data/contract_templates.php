<?php

/*
 * First texts for contracts. They are a start and no legal advice: a lawyer has to read them before they are used.
 * Words with a colon are filled in by themselves. Parts in [square brackets] are written for each client.
 */
$end = <<<'TEXT'
GENERAL
Neither party is responsible for a delay caused by events outside its control, as long as it tells the other party without delay.
Changes to this contract are valid only in writing and when both parties agree.
The laws of the United Republic of Tanzania apply. The parties first try to settle a disagreement by talking. If this does not succeed within 30 days, either party may take it to arbitration or to a court in Tanzania.
TEXT;

$parties = "This contract is between :company, :company_address (\"the Company\"), and :client, :client_address (\"the Client\").\n\n";

return [
    ['name' => 'Service contract', 'type' => 'service', 'body' => $parties.<<<'TEXT'
1. THE WORK
The Company will deliver the following work for the Client:
[describe the work and what will be delivered]

2. TIME
The work starts on :starts_on and ends on :ends_on, provided that the Client gives information, access and answers in time.

3. PRICE AND PAYMENT
The price is :value. Taxes are added as the law requires.
[write when each part is paid]

4. CHANGES
Work that is not described above is agreed in writing, with its price and time, before it starts.

5. ACCEPTANCE
The Client tests each delivery within 10 working days and reports faults in writing. Without a report the delivery counts as accepted.

6. OWNERSHIP
After full payment the Client owns the work that was made for it. The Company keeps its tools and general components, and the Client may use them as part of the work.

7. CONFIDENTIALITY AND DATA
Both parties keep confidential information secret, also after this contract ends. Personal data is handled as the Personal Data Protection Act requires.

8. WARRANTY AND LIABILITY
The Company repairs faults in its own work free of charge for [number] days after acceptance. The liability of each party is limited to the price of this contract, except where the law does not allow a limit.

9. ENDING THE CONTRACT
Either party may end this contract in writing with :notice_days days of notice. The Client pays for the work done until then.

10. 
TEXT.$end],
    ['name' => 'Maintenance and support', 'type' => 'maintenance', 'body' => $parties.<<<'TEXT'
1. THE SERVICE
The Company keeps the following systems running and up to date:
[name the systems]
The service includes updates, repair of faults, backups and help for users. New functions are ordered separately.

2. SUPPORT
The Client reports problems by email, by phone or on the website of the Company. The Company answers and repairs within the times that were agreed for each priority. The times count on working days during working hours.

3. TIME
This contract runs from :starts_on to :ends_on.

4. PRICE AND PAYMENT
The price is :value. Taxes are added as the law requires.
[write how often the Client pays]

5. DUTIES OF THE CLIENT
The Client names one contact person, gives the access that is needed, and does not let others change the systems without telling the Company.

6. CONFIDENTIALITY AND DATA
Both parties keep confidential information secret, also after this contract ends. Personal data is handled as the Personal Data Protection Act requires.

7. LIABILITY
The liability of each party is limited to the price of this contract for one year, except where the law does not allow a limit.

8. ENDING THE CONTRACT
Either party may end this contract in writing with :notice_days days of notice. The Company then hands over the data and the access of the Client.

9. 
TEXT.$end],
    ['name' => 'Monthly hours (retainer)', 'type' => 'retainer', 'body' => $parties.<<<'TEXT'
1. THE SERVICE
The Company keeps :hours hours of work free for the Client in each month. The Client uses them for:
[development, support, advice]

2. HOURS
The Company writes down the time it works and shows it to the Client. Each hour above the agreed number costs :extra_rate, and the Company asks before it starts such work.

3. TIME
This contract runs from :starts_on to :ends_on.

4. PRICE AND PAYMENT
The price is :value for each month, paid in advance. Taxes are added as the law requires.

5. OWNERSHIP
After payment the Client owns the work that was made for it.

6. CONFIDENTIALITY AND DATA
Both parties keep confidential information secret, also after this contract ends. Personal data is handled as the Personal Data Protection Act requires.

7. ENDING THE CONTRACT
Either party may end this contract in writing with :notice_days days of notice.

8. 
TEXT.$end],
    ['name' => 'Non-disclosure agreement', 'type' => 'nda', 'body' => $parties.<<<'TEXT'
1. PURPOSE
The parties want to talk about the following and will share confidential information for it:
[describe the purpose]

2. CONFIDENTIAL INFORMATION
This is all information that one party gives to the other for this purpose and that is not public, such as business plans, prices, customer data, designs and source code.

3. DUTIES
Each party uses the information only for this purpose, protects it as carefully as its own, and shares it only with people who need it and who have the same duties.

4. EXCEPTIONS
These duties do not apply to information that is public without a breach of this contract, that the party knew before, or that the law requires it to give. In that case it tells the other party first, where the law allows it.

5. TIME
This contract starts on :starts_on and ends on :ends_on. The duties stay in force for [number] years after that.

6. RETURN
When the other party asks for it, each party returns or deletes the information.

7. 
TEXT.$end],
];
