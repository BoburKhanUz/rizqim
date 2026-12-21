// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'totals4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Totals4 _$Totals4FromJson(Map<String, dynamic> json) => Totals4(
  received: json['received'] as String,
  refunded: json['refunded'] as String,
  bills: (json['bills'] as num).toInt(),
);

Map<String, dynamic> _$Totals4ToJson(Totals4 instance) => <String, dynamic>{
  'received': instance.received,
  'refunded': instance.refunded,
  'bills': instance.bills,
};
