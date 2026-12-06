// ตรวจสอบฟอร์มก่อนยื่นคำร้องขอออกนอกสถานศึกษา
function validateLeaveForm() {
    const destination = document.getElementById('destination').value.trim();
    const leaveTime = document.getElementById('leave_time').value;
    const returnTime = document.getElementById('return_time').value;
    const reason = document.getElementById('reason').value.trim();

    if (destination.length < 2) {
        alert("กรุณาระบุสถานที่ที่ต้องการไปให้ชัดเจน");
        return false;
    }

    if (reason.length < 5) {
        alert("กรุณาระบุเหตุผลการขออนุญาตให้ชัดเจน (อย่างน้อย 5 ตัวอักษร)");
        return false;
    }

    if (returnTime <= leaveTime) {
        alert("เวลาที่คาดว่าจะกลับ ต้องมากกว่าเวลาที่ขอออกนอกสถานศึกษา");
        return false;
    }

    return confirm("ยืนยันการส่งคำร้องขออนุญาตออกนอกสถานศึกษาใช่หรือไม่?");
}

// ยืนยันการอนุมัติหรือไม่อนุมัติ
function confirmAction(actionType, formElement) {
    if (actionType === 'approve') {
        return confirm("ยืนยันการ 'อนุมัติ' คำร้องนี้และส่งต่อไปยังลำดับถัดไปหรือไม่?");
    } else {
        const reason = prompt("กรุณาระบุเหตุผลที่ไม่อนุมัติ:");
        if (reason === null || reason.trim() === "") {
            alert("ต้องระบุเหตุผลหากไม่อนุมัติคำร้อง");
            return false;
        }
        const inputEl = formElement ? formElement.querySelector('input[name="reject_reason"]') : document.getElementById('reject_reason_input');
        if (inputEl) {
            inputEl.value = reason.trim();
        }
        return true;
    }
}