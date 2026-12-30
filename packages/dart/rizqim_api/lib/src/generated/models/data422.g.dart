// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data422.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data422 _$Data422FromJson(Map<String, dynamic> json) => Data422(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta7.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data422ToJson(Data422 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};
