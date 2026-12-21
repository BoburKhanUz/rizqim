// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data302.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data302 _$Data302FromJson(Map<String, dynamic> json) => Data302(
  members: (json['members'] as List<dynamic>)
      .map((e) => Members.fromJson(e as Map<String, dynamic>))
      .toList(),
  activeCount: (json['active_count'] as num).toInt(),
);

Map<String, dynamic> _$Data302ToJson(Data302 instance) => <String, dynamic>{
  'members': instance.members,
  'active_count': instance.activeCount,
};
