// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'result11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Result11 _$Result11FromJson(Map<String, dynamic> json) => Result11(
  receiptUuid: json['receipt_uuid'] as String,
  lines: (json['lines'] as num).toInt(),
  created: (json['created'] as num).toInt(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Result11ToJson(Result11 instance) => <String, dynamic>{
  'receipt_uuid': instance.receiptUuid,
  'lines': instance.lines,
  'created': instance.created,
  'total': instance.total,
};
