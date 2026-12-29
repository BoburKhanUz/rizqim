// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data329.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data329 _$Data329FromJson(Map<String, dynamic> json) => Data329(
  already: json['already'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data329ToJson(Data329 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};
