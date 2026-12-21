// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data40.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data40 _$Data40FromJson(Map<String, dynamic> json) => Data40(
  writeOff: WriteOff.fromJson(json['write_off'] as Map<String, dynamic>),
  batch: Batch.fromJson(json['batch'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data40ToJson(Data40 instance) => <String, dynamic>{
  'write_off': instance.writeOff,
  'batch': instance.batch,
};
