// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'result10.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Result10 _$Result10FromJson(Map<String, dynamic> json) => Result10(
  receiptUuid: json['receipt_uuid'] as String,
  lines: (json['lines'] as num).toInt(),
  created: (json['created'] as num).toInt(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Result10ToJson(Result10 instance) => <String, dynamic>{
  'receipt_uuid': instance.receiptUuid,
  'lines': instance.lines,
  'created': instance.created,
  'total': instance.total,
};
