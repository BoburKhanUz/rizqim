// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data293.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data293 _$Data293FromJson(Map<String, dynamic> json) => Data293(
  already: json['already'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data293ToJson(Data293 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};
