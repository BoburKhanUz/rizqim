// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data409.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data409 _$Data409FromJson(Map<String, dynamic> json) => Data409(
  members: (json['members'] as List<dynamic>)
      .map((e) => Members.fromJson(e as Map<String, dynamic>))
      .toList(),
  activeCount: (json['active_count'] as num).toInt(),
);

Map<String, dynamic> _$Data409ToJson(Data409 instance) => <String, dynamic>{
  'members': instance.members,
  'active_count': instance.activeCount,
};
