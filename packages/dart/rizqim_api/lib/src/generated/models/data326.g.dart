// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data326.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data326 _$Data326FromJson(Map<String, dynamic> json) => Data326(
  requestId: json['request_id'] as String,
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
);

Map<String, dynamic> _$Data326ToJson(Data326 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
};
