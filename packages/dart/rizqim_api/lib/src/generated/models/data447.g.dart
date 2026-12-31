// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data447.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data447 _$Data447FromJson(Map<String, dynamic> json) => Data447(
  members: (json['members'] as List<dynamic>)
      .map((e) => Members.fromJson(e as Map<String, dynamic>))
      .toList(),
  activeCount: (json['active_count'] as num).toInt(),
);

Map<String, dynamic> _$Data447ToJson(Data447 instance) => <String, dynamic>{
  'members': instance.members,
  'active_count': instance.activeCount,
};
