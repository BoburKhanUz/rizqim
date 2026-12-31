// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'same_as.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

SameAs _$SameAsFromJson(Map<String, dynamic> json) => SameAs(
  uuid: json['uuid'] as String,
  receivedAt: json['received_at'] as String,
  createdBy: json['created_by'] as String?,
);

Map<String, dynamic> _$SameAsToJson(SameAs instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'received_at': instance.receivedAt,
  'created_by': instance.createdBy,
};
