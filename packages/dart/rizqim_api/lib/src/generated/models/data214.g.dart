// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data214.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data214 _$Data214FromJson(Map<String, dynamic> json) => Data214(
  tips: (json['tips'] as List<dynamic>)
      .map((e) => Tips.fromJson(e as Map<String, dynamic>))
      .toList(),
  truncated: json['truncated'] as bool,
);

Map<String, dynamic> _$Data214ToJson(Data214 instance) => <String, dynamic>{
  'tips': instance.tips,
  'truncated': instance.truncated,
};
