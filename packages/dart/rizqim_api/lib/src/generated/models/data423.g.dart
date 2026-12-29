// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data423.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data423 _$Data423FromJson(Map<String, dynamic> json) => Data423(
  members: (json['members'] as List<dynamic>)
      .map((e) => Members.fromJson(e as Map<String, dynamic>))
      .toList(),
  activeCount: (json['active_count'] as num).toInt(),
);

Map<String, dynamic> _$Data423ToJson(Data423 instance) => <String, dynamic>{
  'members': instance.members,
  'active_count': instance.activeCount,
};
