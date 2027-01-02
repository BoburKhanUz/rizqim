// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data17.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data17 _$Data17FromJson(Map<String, dynamic> json) => Data17(
  places: (json['places'] as List<dynamic>)
      .map((e) => Places2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data17ToJson(Data17 instance) => <String, dynamic>{
  'places': instance.places,
};
