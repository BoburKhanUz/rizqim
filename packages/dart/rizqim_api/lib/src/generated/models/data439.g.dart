// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data439.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data439 _$Data439FromJson(Map<String, dynamic> json) => Data439(
  members: (json['members'] as List<dynamic>)
      .map((e) => Members.fromJson(e as Map<String, dynamic>))
      .toList(),
  activeCount: (json['active_count'] as num).toInt(),
);

Map<String, dynamic> _$Data439ToJson(Data439 instance) => <String, dynamic>{
  'members': instance.members,
  'active_count': instance.activeCount,
};
