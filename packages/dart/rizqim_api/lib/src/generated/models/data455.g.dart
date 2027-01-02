// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data455.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data455 _$Data455FromJson(Map<String, dynamic> json) => Data455(
  members: (json['members'] as List<dynamic>)
      .map((e) => Members.fromJson(e as Map<String, dynamic>))
      .toList(),
  activeCount: (json['active_count'] as num).toInt(),
);

Map<String, dynamic> _$Data455ToJson(Data455 instance) => <String, dynamic>{
  'members': instance.members,
  'active_count': instance.activeCount,
};
