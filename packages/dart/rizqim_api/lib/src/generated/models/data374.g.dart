// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data374.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data374 _$Data374FromJson(Map<String, dynamic> json) => Data374(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data374ToJson(Data374 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
