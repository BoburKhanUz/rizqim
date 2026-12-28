// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data413.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data413 _$Data413FromJson(Map<String, dynamic> json) => Data413(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data413ToJson(Data413 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};
