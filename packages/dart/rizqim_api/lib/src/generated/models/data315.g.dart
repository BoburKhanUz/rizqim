// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data315.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data315 _$Data315FromJson(Map<String, dynamic> json) => Data315(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data315ToJson(Data315 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
