// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data436.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data436 _$Data436FromJson(Map<String, dynamic> json) => Data436(
  requestId: json['request_id'] as String,
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
);

Map<String, dynamic> _$Data436ToJson(Data436 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
};
