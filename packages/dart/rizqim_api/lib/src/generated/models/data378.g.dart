// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data378.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data378 _$Data378FromJson(Map<String, dynamic> json) => Data378(
  settlement: Settlement4.fromJson(json['settlement'] as Map<String, dynamic>),
  bill: Bill.fromJson(json['bill'] as Map<String, dynamic>),
  excessShort: json['excess_short'] == null
      ? null
      : ExcessShort.fromJson(json['excess_short'] as Map<String, dynamic>),
  refundEntries: (json['refund_entries'] as List<dynamic>)
      .map((e) => RefundEntries.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data378ToJson(Data378 instance) => <String, dynamic>{
  'settlement': instance.settlement,
  'bill': instance.bill,
  'excess_short': instance.excessShort,
  'refund_entries': instance.refundEntries,
};
