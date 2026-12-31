// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data443.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data443 _$Data443FromJson(Map<String, dynamic> json) => Data443(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data443ToJson(Data443 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
