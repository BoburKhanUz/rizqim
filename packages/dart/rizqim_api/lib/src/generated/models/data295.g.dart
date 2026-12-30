// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data295.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data295 _$Data295FromJson(Map<String, dynamic> json) => Data295(
  businessDate: json['business_date'] as String,
  timezone: json['timezone'] as String,
  generatedAt: json['generated_at'] as String,
  basis: json['basis'] as String,
  finalValue: json['final'] as bool,
  store: Store7.fromJson(json['store'] as Map<String, dynamic>),
  sales: Sales.fromJson(json['sales'] as Map<String, dynamic>),
  byTender: (json['by_tender'] as List<dynamic>)
      .map((e) => ByTender2.fromJson(e as Map<String, dynamic>))
      .toList(),
  byWaiter: (json['by_waiter'] as List<dynamic>)
      .map((e) => ByWaiter.fromJson(e as Map<String, dynamic>))
      .toList(),
  discounts: Discounts.fromJson(json['discounts'] as Map<String, dynamic>),
  voids: Voids.fromJson(json['voids'] as Map<String, dynamic>),
  refunds: Refunds2.fromJson(json['refunds'] as Map<String, dynamic>),
  cash: Cash2.fromJson(json['cash'] as Map<String, dynamic>),
  repayments: Repayments.fromJson(json['repayments'] as Map<String, dynamic>),
  deposits: Deposits.fromJson(json['deposits'] as Map<String, dynamic>),
  batchWriteoffs: BatchWriteoffs.fromJson(
    json['batch_writeoffs'] as Map<String, dynamic>,
  ),
  shifts: (json['shifts'] as List<dynamic>)
      .map((e) => Shifts4.fromJson(e as Map<String, dynamic>))
      .toList(),
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches8.fromJson(e as Map<String, dynamic>))
      .toList(),
  online: Online.fromJson(json['online'] as Map<String, dynamic>),
  latePayments: LatePayments.fromJson(
    json['late_payments'] as Map<String, dynamic>,
  ),
  grandTotal: json['grand_total'] as String,
  unassignedPayments: UnassignedPayments.fromJson(
    json['unassigned_payments'] as Map<String, dynamic>,
  ),
  topProducts: (json['top_products'] as List<dynamic>)
      .map((e) => TopProducts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  compare: Compare.fromJson(json['compare'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data295ToJson(Data295 instance) => <String, dynamic>{
  'business_date': instance.businessDate,
  'timezone': instance.timezone,
  'generated_at': instance.generatedAt,
  'basis': instance.basis,
  'final': instance.finalValue,
  'store': instance.store,
  'sales': instance.sales,
  'by_tender': instance.byTender,
  'by_waiter': instance.byWaiter,
  'discounts': instance.discounts,
  'voids': instance.voids,
  'refunds': instance.refunds,
  'cash': instance.cash,
  'repayments': instance.repayments,
  'deposits': instance.deposits,
  'batch_writeoffs': instance.batchWriteoffs,
  'shifts': instance.shifts,
  'branches': instance.branches,
  'online': instance.online,
  'late_payments': instance.latePayments,
  'grand_total': instance.grandTotal,
  'unassigned_payments': instance.unassignedPayments,
  'top_products': instance.topProducts,
  'compare': instance.compare,
};
