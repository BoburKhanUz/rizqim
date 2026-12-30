// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data422.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data422 _$Data422FromJson(Map<String, dynamic> json) => Data422(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data422ToJson(Data422 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};
