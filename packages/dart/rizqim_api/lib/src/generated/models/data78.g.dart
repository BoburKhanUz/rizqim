// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data78.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data78 _$Data78FromJson(Map<String, dynamic> json) => Data78(
  writeOff: WriteOff.fromJson(json['write_off'] as Map<String, dynamic>),
  batch: Batch.fromJson(json['batch'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data78ToJson(Data78 instance) => <String, dynamic>{
  'write_off': instance.writeOff,
  'batch': instance.batch,
};
