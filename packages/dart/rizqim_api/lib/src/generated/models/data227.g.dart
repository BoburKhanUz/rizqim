// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data227.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data227 _$Data227FromJson(Map<String, dynamic> json) => Data227(
  extras: (json['extras'] as List<dynamic>)
      .map((e) => Extras.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data227ToJson(Data227 instance) => <String, dynamic>{
  'extras': instance.extras,
};
