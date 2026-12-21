// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data268.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data268 _$Data268FromJson(Map<String, dynamic> json) => Data268(
  qrs: (json['qrs'] as List<dynamic>)
      .map((e) => Qrs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data268ToJson(Data268 instance) => <String, dynamic>{
  'qrs': instance.qrs,
};
