// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data421.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data421 _$Data421FromJson(Map<String, dynamic> json) => Data421(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data421ToJson(Data421 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
