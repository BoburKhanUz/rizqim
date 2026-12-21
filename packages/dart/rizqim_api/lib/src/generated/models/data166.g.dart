// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data166.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data166 _$Data166FromJson(Map<String, dynamic> json) => Data166(
  branchId: (json['branch_id'] as num).toInt(),
  keyId: (json['key_id'] as num).toInt(),
  rotatedAt: json['rotated_at'] as String?,
  port: (json['port'] as num).toInt(),
  hub: json['hub'] == null
      ? null
      : Hub3.fromJson(json['hub'] as Map<String, dynamic>),
  candidates: (json['candidates'] as List<dynamic>)
      .map((e) => Candidates3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data166ToJson(Data166 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'key_id': instance.keyId,
  'rotated_at': instance.rotatedAt,
  'port': instance.port,
  'hub': instance.hub,
  'candidates': instance.candidates,
};
