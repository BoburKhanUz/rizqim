// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data432.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data432 _$Data432FromJson(Map<String, dynamic> json) => Data432(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data432ToJson(Data432 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
