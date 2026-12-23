// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data277.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data277 _$Data277FromJson(Map<String, dynamic> json) => Data277(
  already: json['already'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data277ToJson(Data277 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};
