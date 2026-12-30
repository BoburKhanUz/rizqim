// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data388.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data388 _$Data388FromJson(Map<String, dynamic> json) => Data388(
  settlement: Settlement4.fromJson(json['settlement'] as Map<String, dynamic>),
  bill: Bill.fromJson(json['bill'] as Map<String, dynamic>),
  excessShort: json['excess_short'] == null
      ? null
      : ExcessShort.fromJson(json['excess_short'] as Map<String, dynamic>),
  refundEntries: (json['refund_entries'] as List<dynamic>)
      .map((e) => RefundEntries.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data388ToJson(Data388 instance) => <String, dynamic>{
  'settlement': instance.settlement,
  'bill': instance.bill,
  'excess_short': instance.excessShort,
  'refund_entries': instance.refundEntries,
};
