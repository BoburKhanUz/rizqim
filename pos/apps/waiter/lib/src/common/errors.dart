import 'package:pos_data/pos_data.dart';
import 'package:rizqim_api/rizqim_api.dart';

/// Xatoning ofitsiantga ko'rsatiladigan o'zbekcha matni. Oyna yopilgani ([PosApprovalCancelled]) xato emas: bo'sh
/// matn qaytadi, chaqiruvchi hech narsa ko'rsatmaydi.
String describeError(Object error) {
  if (error is PosApprovalCancelled) return '';
  if (error is PosNetworkException) {
    return "Aloqa yo'q. Hozircha faqat ko'rish mumkin: aloqa qaytgach amalni takrorlang.";
  }
  if (error is PosVersionConflict) {
    return "Buyurtmani boshqa qurilma o'zgartirdi. Ro'yxat yangilandi, amalni qayta bajaring.";
  }
  if (error is PosApprovalRequired) {
    return "Bu buyurtma boshqa ofitsiantniki: uni o'zgartirish uchun menejer tasdig'i kerak.";
  }
  if (error is PosApprovalRejected) {
    return switch (error.reason) {
      PosReasons.approverNotAllowed => "Bu xodim tasdiqlay olmaydi. Menejer yoki biznes egasi o'z PIN'ini kiritsin.",
      PosReasons.approvalExpired =>
        "Tasdiq muddati o'tdi. Menejer PIN'ini qayta kiriting.",
      PosReasons.approvalUsed =>
        "Bu tasdiq allaqachon ishlatilgan. Menejer PIN'ini qayta kiriting.",
      _ => error.message,
    };
  }
  if (error is PosConflict && error.reason == PosReasons.paidBillAffected) {
    // P3-35: the waiter cannot refund; the cashier does it first
    return "Bu buyurtmaning schyoti to'lana boshlagan: bu o'zgarish to'langan taomga yoki xizmat haqiga tegadi. "
        "Buyurtma o'zgarmadi — kassirga ayting: u avval to'lovni qaytaradi.";
  }
  if (error is PosModuleDisabled) {
    // P6: the button showed from an old bootstrap; the branch has the feature off now
    return "Bu imkoniyat filialda o'chirilgan. Ilovani qayta oching yoki menejerga ayting.";
  }
  if (error is PosConflict && error.reason == 'bill_stale') {
    // P6 review C4: the till split the bill and the order changed since; the server never prints the old total
    return "Schyot chiqqandan keyin buyurtma o'zgardi: yangi schyotni kassir tuzadi. Eski schyot chiqarilmadi.";
  }
  if (error is PosValidationException) return error.firstError;
  if (error is ApiException) return error.message;
  return "Kutilmagan xato. Qayta urinib ko'ring.";
}
