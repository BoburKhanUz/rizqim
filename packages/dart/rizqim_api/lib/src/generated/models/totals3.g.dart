// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'totals3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Totals3 _$Totals3FromJson(Map<String, dynamic> json) => Totals3(
  received: json['received'] as String,
  refunded: json['refunded'] as String,
  bills: (json['bills'] as num).toInt(),
);

Map<String, dynamic> _$Totals3ToJson(Totals3 instance) => <String, dynamic>{
  'received': instance.received,
  'refunded': instance.refunded,
  'bills': instance.bills,
};
