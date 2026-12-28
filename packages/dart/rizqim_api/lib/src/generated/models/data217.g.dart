// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data217.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data217 _$Data217FromJson(Map<String, dynamic> json) => Data217(
  extras: (json['extras'] as List<dynamic>)
      .map((e) => Extras.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data217ToJson(Data217 instance) => <String, dynamic>{
  'extras': instance.extras,
};
