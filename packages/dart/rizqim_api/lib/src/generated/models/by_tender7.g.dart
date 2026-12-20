// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'by_tender7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

ByTender7 _$ByTender7FromJson(Map<String, dynamic> json) => ByTender7(
  tender: json['tender'] as String,
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
);

Map<String, dynamic> _$ByTender7ToJson(ByTender7 instance) => <String, dynamic>{
  'tender': instance.tender,
  'count': instance.count,
  'amount': instance.amount,
};
