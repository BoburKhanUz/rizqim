// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'report2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Report2 _$Report2FromJson(Map<String, dynamic> json) => Report2(
  shiftUuid: json['shift_uuid'] as String,
  generatedAt: json['generated_at'] as String,
  period: Period15.fromJson(json['period'] as Map<String, dynamic>),
  sales: Sales6.fromJson(json['sales'] as Map<String, dynamic>),
  byTender: (json['by_tender'] as List<dynamic>)
      .map((e) => ByTender4.fromJson(e as Map<String, dynamic>))
      .toList(),
  cards: (json['cards'] as List<dynamic>)
      .map((e) => Cards2.fromJson(e as Map<String, dynamic>))
      .toList(),
  qrProviders: (json['qr_providers'] as List<dynamic>)
      .map((e) => QrProviders2.fromJson(e as Map<String, dynamic>))
      .toList(),
  byChannel: (json['by_channel'] as List<dynamic>)
      .map((e) => ByChannel4.fromJson(e as Map<String, dynamic>))
      .toList(),
  byWaiter: (json['by_waiter'] as List<dynamic>)
      .map((e) => ByWaiter3.fromJson(e as Map<String, dynamic>))
      .toList(),
  discounts: Discounts3.fromJson(json['discounts'] as Map<String, dynamic>),
  voids: Voids3.fromJson(json['voids'] as Map<String, dynamic>),
  batchWriteoffs: BatchWriteoffs3.fromJson(
    json['batch_writeoffs'] as Map<String, dynamic>,
  ),
  refunds: Refunds11.fromJson(json['refunds'] as Map<String, dynamic>),
  deposits: Deposits3.fromJson(json['deposits'] as Map<String, dynamic>),
  credit: Credit5.fromJson(json['credit'] as Map<String, dynamic>),
  tips: Tips14.fromJson(json['tips'] as Map<String, dynamic>),
  vouchers: Vouchers3.fromJson(json['vouchers'] as Map<String, dynamic>),
  banquets: Banquets2.fromJson(json['banquets'] as Map<String, dynamic>),
  cash: Cash5.fromJson(json['cash'] as Map<String, dynamic>),
  movements: (json['movements'] as List<dynamic>)
      .map((e) => Movements3.fromJson(e as Map<String, dynamic>))
      .toList(),
  unreceipted: json['unreceipted'] == null
      ? null
      : Unreceipted2.fromJson(json['unreceipted'] as Map<String, dynamic>),
  manualReceipts: json['manual_receipts'] == null
      ? null
      : ManualReceipts2.fromJson(
          json['manual_receipts'] as Map<String, dynamic>,
        ),
  refundedWithoutReceipt: json['refunded_without_receipt'] == null
      ? null
      : RefundedWithoutReceipt2.fromJson(
          json['refunded_without_receipt'] as Map<String, dynamic>,
        ),
  onlineOrders: json['online_orders'] == null
      ? null
      : OnlineOrders2.fromJson(json['online_orders'] as Map<String, dynamic>),
  selfDeliveryCash: (json['self_delivery_cash'] as List<dynamic>?)
      ?.map((e) => SelfDeliveryCash2.fromJson(e as Map<String, dynamic>))
      .toList(),
  continued: json['continued'] == null
      ? null
      : Continued2.fromJson(json['continued'] as Map<String, dynamic>),
  tenderChanges: json['tender_changes'] == null
      ? null
      : TenderChanges2.fromJson(json['tender_changes'] as Map<String, dynamic>),
  latePayments: json['late_payments'] == null
      ? null
      : LatePayments3.fromJson(json['late_payments'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Report2ToJson(Report2 instance) => <String, dynamic>{
  'shift_uuid': instance.shiftUuid,
  'generated_at': instance.generatedAt,
  'unreceipted': instance.unreceipted,
  'manual_receipts': instance.manualReceipts,
  'refunded_without_receipt': instance.refundedWithoutReceipt,
  'period': instance.period,
  'sales': instance.sales,
  'by_tender': instance.byTender,
  'cards': instance.cards,
  'qr_providers': instance.qrProviders,
  'by_channel': instance.byChannel,
  'online_orders': instance.onlineOrders,
  'self_delivery_cash': instance.selfDeliveryCash,
  'by_waiter': instance.byWaiter,
  'discounts': instance.discounts,
  'continued': instance.continued,
  'tender_changes': instance.tenderChanges,
  'late_payments': instance.latePayments,
  'voids': instance.voids,
  'batch_writeoffs': instance.batchWriteoffs,
  'refunds': instance.refunds,
  'deposits': instance.deposits,
  'credit': instance.credit,
  'tips': instance.tips,
  'vouchers': instance.vouchers,
  'banquets': instance.banquets,
  'cash': instance.cash,
  'movements': instance.movements,
};
