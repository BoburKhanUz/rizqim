// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data473.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data473 _$Data473FromJson(Map<String, dynamic> json) => Data473(
  members: (json['members'] as List<dynamic>)
      .map((e) => Members.fromJson(e as Map<String, dynamic>))
      .toList(),
  activeCount: (json['active_count'] as num).toInt(),
);

Map<String, dynamic> _$Data473ToJson(Data473 instance) => <String, dynamic>{
  'members': instance.members,
  'active_count': instance.activeCount,
};
