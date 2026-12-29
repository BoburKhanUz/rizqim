// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data410.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data410 _$Data410FromJson(Map<String, dynamic> json) => Data410(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta7.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data410ToJson(Data410 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};
