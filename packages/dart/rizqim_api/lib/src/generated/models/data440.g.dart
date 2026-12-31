// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data440.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data440 _$Data440FromJson(Map<String, dynamic> json) => Data440(
  members: (json['members'] as List<dynamic>)
      .map((e) => Members.fromJson(e as Map<String, dynamic>))
      .toList(),
  activeCount: (json['active_count'] as num).toInt(),
);

Map<String, dynamic> _$Data440ToJson(Data440 instance) => <String, dynamic>{
  'members': instance.members,
  'active_count': instance.activeCount,
};
