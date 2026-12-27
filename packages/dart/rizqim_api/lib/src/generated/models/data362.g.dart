// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data362.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data362 _$Data362FromJson(Map<String, dynamic> json) => Data362(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data362ToJson(Data362 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
